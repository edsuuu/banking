<?php

declare(strict_types=1);

namespace App\Services\Cards;

use App\Domain\Cards\InvoiceItemKind;
use App\Domain\Cards\InvoiceStatus;
use App\Domain\Ledger\Posting;
use App\Exceptions\Cards\CardException;
use App\Exceptions\Wallet\WalletException;
use App\Models\Card;
use App\Models\CardInvoice;
use App\Models\LedgerTransaction;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\RecentConfirmation;
use App\Services\Ledger\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class CardInvoiceService
{
    public function __construct(private LedgerService $ledger, private BusinessDate $businessDate) {}

    /**
     * Fecha a fatura aberta e abre a seguinte. Sem nada a pagar, ela já fecha como paga, e o crédito que sobra segue
     * para a seguinte por duas linhas que se anulam: nenhum dinheiro anda.
     */
    public function close(CardInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            Card::lock($invoice->card_id);
            $total = $invoice->totalCents();
            $status = $total > 0 ? InvoiceStatus::Closed : InvoiceStatus::Paid;

            if (CardInvoice::query()->whereKey($invoice->id)->where('status', InvoiceStatus::Open)->update(['status' => $status]) !== 1) {
                return;
            }

            $next = $invoice->following(1);
            CardInvoice::query()->whereKey($next->id)->update(['status' => InvoiceStatus::Open]);

            if ($total < 0) {
                $carried = ['kind' => InvoiceItemKind::CreditCarried, 'posted_on' => $this->businessDate->today()];
                $invoice->items()->create([...$carried, 'amount_cents' => -$total, 'description' => "Crédito levado para a fatura de {$next->month()}"]);
                $next->items()->create([...$carried, 'amount_cents' => $total, 'description' => "Crédito da fatura de {$invoice->month()}"]);
            }

            $this->log('[INFO] fatura fechada', ['card_invoice_id' => $invoice->id, 'card_id' => $invoice->card_id, 'status' => $status->value, 'total_cents' => $total]);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    public function markOverdue(CardInvoice $invoice): void
    {
        if (CardInvoice::query()->whereKey($invoice->id)->where('status', InvoiceStatus::Closed)->update(['status' => InvoiceStatus::Overdue]) === 1) {
            $this->log('[WARN] fatura venceu sem pagamento', ['card_invoice_id' => $invoice->id, 'card_id' => $invoice->card_id], 'warning');
        }
    }

    /**
     * Só o total, e só depois de fechada. Pagar de novo devolve o pagamento que já foi feito.
     *
     * @throws WalletException
     */
    public function pay(CardInvoice $invoice, RecentConfirmation $confirmation): LedgerTransaction
    {
        return DB::transaction(function () use ($invoice): LedgerTransaction {
            $card = Card::lock($invoice->card_id);
            $invoice = $invoice->refresh();

            if (! is_null($invoice->paid_transaction_id)) {
                return LedgerTransaction::query()->findOrFail($invoice->paid_transaction_id);
            }

            if (! $invoice->status->isPayable()) {
                throw new CardException($invoice->status === InvoiceStatus::Paid ? 'Esta fatura não tem nada a pagar.' : 'Esta fatura ainda não fechou. Ela pode ser paga a partir de '.$invoice->closes_on->format('d/m/Y').'.');
            }

            $total = $invoice->totalCents();
            $transaction = $this->ledger->post("card-invoice:{$invoice->id}:payment", 'card_invoice_payment', (new Posting)
                ->debit("customer:{$card->wallet_id}", $total, "Pagamento da fatura de {$invoice->month()}")
                ->credit($card->ledgerCode(), $total, "Pagamento da fatura de {$invoice->month()}"));

            $updated = CardInvoice::query()
                ->whereKey($invoice->id)
                ->whereIn('status', [InvoiceStatus::Closed, InvoiceStatus::Overdue])
                ->update(['status' => InvoiceStatus::Paid, 'paid_transaction_id' => $transaction->id]);

            if ($updated !== 1) {
                throw new CardException('Esta fatura mudou enquanto você pagava. Atualize a página.');
            }

            Card::query()->whereKey($card->id)->decrement('used_cents', $total);
            $invoice->items()->create([
                'kind' => InvoiceItemKind::Payment,
                'amount_cents' => -$total,
                'description' => 'Pagamento pela conta',
                'ledger_transaction_id' => $transaction->id,
                'posted_on' => $this->businessDate->today(),
            ]);
            $this->log('[INFO] fatura paga', ['card_invoice_id' => $invoice->id, 'card_id' => $card->id, 'ledger_transaction_id' => $transaction->id, 'total_cents' => $total]);

            return $transaction;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Leva para a conta o saldo credor, menos o crédito provisório de compra ainda em contestação. Crédito que já segura
     * uma compra autorizada também fica: sem ele, o uso passaria do limite.
     *
     * @throws WalletException
     */
    public function receiveCredit(Card $card, string $operationKey): LedgerTransaction
    {
        return DB::transaction(function () use ($card, $operationKey): LedgerTransaction {
            $card = Card::lock($card->id);
            $key = "card-credit:{$card->id}:".mb_trim($operationKey);
            $existing = LedgerTransaction::query()->where('idempotency_key', $key)->first();

            if (! is_null($existing)) {
                return $existing;
            }

            $balance = $card->balanceCents();
            $credit = $balance - $card->contestedCents();

            if ($credit <= 0) {
                throw new CardException($balance > 0 ? 'Este crédito espera a decisão de uma compra em contestação.' : 'Não há crédito do cartão para receber.');
            }

            $transaction = $this->ledger->post($key, 'card_credit_cashout', (new Posting)
                ->debit($card->ledgerCode(), $credit, 'Crédito do cartão levado para a conta')
                ->credit("customer:{$card->wallet_id}", $credit, 'Crédito do cartão recebido'));

            $updated = Card::query()->whereKey($card->id)->whereRaw('used_cents + ? <= limit_cents', [$credit])->increment('used_cents', $credit);

            if ($updated !== 1) {
                throw new CardException('Este crédito cobre uma compra que está esperando confirmação da loja. Receba depois que ela for confirmada ou cancelada.');
            }

            $card->openInvoice()->items()->create([
                'kind' => InvoiceItemKind::CreditReceived,
                'amount_cents' => $credit,
                'description' => 'Crédito recebido na conta',
                'ledger_transaction_id' => $transaction->id,
                'posted_on' => $this->businessDate->today(),
            ]);
            $this->log('[INFO] crédito do cartão recebido na conta', ['card_id' => $card->id, 'ledger_transaction_id' => $transaction->id, 'amount_cents' => $credit]);

            return $transaction;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @param  array<string, int|string>  $context
     */
    private function log(string $message, array $context, string $level = 'info'): void
    {
        DB::afterCommit(fn () => Log::channel('cards')->log($level, $message, $context));
    }
}

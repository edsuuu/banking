<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Blocks\BlockStatus;
use App\Domain\Cards\DisputeStatus;
use App\Domain\Cards\InvoiceItemKind;
use App\Domain\Cards\InvoiceStatus;
use App\Domain\Cards\PurchaseStatus;
use App\Domain\Consortium\BidStatus;
use App\Domain\Debts\AgreementStatus;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Loans\InstallmentStatus;
use App\Domain\Pix\MedStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * O que o bank:audit não enxerga: o livro pode fechar em zero com o registro de um lado faltando do outro.
 */
trait WithBankInvariants
{
    protected function assertBankInvariants(): void
    {
        $this->artisan('bank:audit')->assertExitCode(0);

        $this->assertOneRecordPerTransaction('withdrawal_hold', DB::table('withdrawal_requests'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('pix', DB::table('pix_payments'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('pix_refund', DB::table('pix_refunds'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('loan_disbursement', DB::table('loans'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('loan_installment', DB::table('loan_installments'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('agreement_installment', DB::table('debt_agreement_installments'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('consortium_bid', DB::table('consortium_bids'), 'hold_transaction_id');
        $this->assertOneRecordPerTransaction('consortium_installment', DB::table('consortium_installments')->whereNull('consortium_bid_id'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('card_purchase', DB::table('card_purchases'), 'capture_transaction_id');
        $this->assertOneRecordPerTransaction('card_refund', DB::table('card_refunds'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('card_invoice_payment', DB::table('card_invoices'), 'paid_transaction_id');
        $this->assertOneRecordPerTransaction('card_credit_cashout', DB::table('card_invoice_items')->where('kind', InvoiceItemKind::CreditReceived->value), 'ledger_transaction_id');

        $this->assertOneRecordPerTransaction('card_dispute_provisional', DB::table('card_disputes'), 'provisional_transaction_id');
        $this->assertOneRecordPerTransaction('card_dispute_won', DB::table('card_disputes')->whereIn('status', [DisputeStatus::Won->value, DisputeStatus::WonByTimeout->value]), 'result_transaction_id');
        $this->assertOneRecordPerTransaction('card_dispute_lost', DB::table('card_disputes')->where('status', DisputeStatus::Lost->value), 'result_transaction_id');

        $this->assertHeldMatchesWhatIsWaiting();
        $this->assertRefundsMatch();
        $this->assertReceivablesMatch();
        $this->assertCardsMatch();
        $this->assertDisputesMatch();
        $this->assertReviewsMatch();
        $this->assertContestsMatch();

        foreach (DB::table('consortium_groups')->whereNotNull('closed_on')->pluck('id') as $groupId) {
            $this->assertSame(0, $this->balanceOfAccount("consortium_fund:{$groupId}"), "o fundo comum do grupo encerrado {$groupId} sobrou");
        }
    }

    private function assertOneRecordPerTransaction(string $kind, Builder $records, string $column): void
    {
        $posted = DB::table('ledger_transactions')->where('kind', $kind)->orderBy('id')->pluck('id')->map(intval(...))->all();
        $recorded = $records->whereNotNull($column)->orderBy($column)->pluck($column)->map(intval(...))->all();

        $this->assertSame($posted, $recorded, "lançamentos '{$kind}' e registros não batem um a um");
    }

    private function assertHeldMatchesWhatIsWaiting(): void
    {
        foreach (DB::table('wallets')->whereNotNull('opened_at')->pluck('id') as $walletId) {
            $waiting = DB::table('withdrawal_requests')->where('wallet_id', $walletId)->where('status', 'pending')->sum('amount_cents')
                + DB::table('wallet_holds')->where('wallet_id', $walletId)->where('status', 'active')->sum('amount_cents')
                + DB::table('consortium_bids')->join('consortium_quotas', 'consortium_quotas.id', '=', 'consortium_bids.consortium_quota_id')
                    ->where('consortium_quotas.wallet_id', $walletId)->where('consortium_bids.status', BidStatus::Held->value)->sum('consortium_bids.amount_cents');

            $this->assertSame((int) $waiting, $this->balanceOfAccount("held:{$walletId}"), "o retido da conta {$walletId} não é o que está esperando");
        }
    }

    private function assertRefundsMatch(): void
    {
        foreach (DB::table('pix_payments')->get() as $payment) {
            $refunded = (int) DB::table('pix_refunds')->where('pix_payment_id', $payment->id)->sum('amount_cents');

            $this->assertSame($refunded, (int) $payment->refunded_cents, "Pix {$payment->id}: a soma das devoluções não é a guardada");
            $this->assertLessThanOrEqual((int) $payment->amount_cents, $refunded, "Pix {$payment->id}: devolveu mais do que recebeu");
        }
    }

    private function assertReceivablesMatch(): void
    {
        $loans = DB::table('loan_installments')->whereIn('status', [InstallmentStatus::Open->value, InstallmentStatus::Overdue->value])
            ->sum(DB::raw('amortization_cents - paid_amortization_cents'));
        $agreements = DB::table('debt_agreement_installments')->join('debt_agreements', 'debt_agreements.id', '=', 'debt_agreement_installments.debt_agreement_id')
            ->where('debt_agreements.status', AgreementStatus::Active->value)->whereNull('debt_agreement_installments.paid_on')->sum('principal_cents');

        $this->assertSame((int) $loans, -$this->balanceOfAccount('loans_receivable'), 'o a receber de empréstimo não é o que falta nas parcelas');
        $this->assertSame((int) $agreements, -$this->balanceOfAccount('agreements_receivable'), 'o a receber de acordo não é o que falta nas parcelas');
    }

    private function assertCardsMatch(): void
    {
        foreach (DB::table('cards')->get() as $card) {
            $balance = $this->balanceOfAccount("card_receivable:{$card->id}");
            $purchases = DB::table('card_purchases')->where('card_id', $card->id);
            $authorized = (int) (clone $purchases)->where('status', PurchaseStatus::Authorized->value)->sum('amount_cents');
            $items = DB::table('card_invoice_items')->join('card_invoices', 'card_invoices.id', '=', 'card_invoice_items.card_invoice_id')->where('card_id', $card->id);

            $this->assertSame($authorized - $balance, (int) $card->used_cents, "cartão {$card->id}: o limite em uso não é o autorizado mais o que se deve");
            // Só a contestação perdida cobra de novo sem olhar o limite, e nunca mais do que ela mesma vale.
            $lost = (int) DB::table('card_disputes')->join('card_purchases', 'card_purchases.id', '=', 'card_disputes.card_purchase_id')->where('card_id', $card->id)->where('card_disputes.status', DisputeStatus::Lost->value)->sum('card_disputes.amount_cents');
            $this->assertLessThanOrEqual($card->limit_cents + $lost, (int) $card->used_cents, "cartão {$card->id}: o uso passou do limite");
            $this->assertSame(-$balance, (int) (clone $items)->sum('amount_cents'), "cartão {$card->id}: a soma das faturas não é o que se deve");
            $this->assertSame(1, DB::table('card_invoices')->where('card_id', $card->id)->where('status', InvoiceStatus::Open->value)->count(), "cartão {$card->id}: tem de haver uma fatura aberta, e uma só");
            $this->assertSame(0, (int) (clone $items)->where('card_invoices.status', InvoiceStatus::Paid->value)->sum('amount_cents'), "cartão {$card->id}: fatura paga não soma zero");

            foreach ((clone $purchases)->get() as $purchase) {
                $returned = (int) DB::table('card_refunds')->where('card_purchase_id', $purchase->id)->sum('amount_cents')
                    + (int) DB::table('card_disputes')->where('card_purchase_id', $purchase->id)->where('status', '!=', DisputeStatus::Lost->value)->sum('amount_cents');
                $billed = (int) DB::table('card_invoice_items')->where('card_purchase_id', $purchase->id)->sum('amount_cents');
                $isCaptured = $purchase->status === PurchaseStatus::Captured->value;

                $this->assertSame($returned, (int) $purchase->returned_cents, "compra {$purchase->id}: estornos e contestações não somam o guardado");
                $this->assertLessThanOrEqual((int) $purchase->amount_cents, $returned, "compra {$purchase->id}: voltou mais do que custou");
                $this->assertSame($isCaptured ? $purchase->amount_cents - $returned : 0, $billed, "compra {$purchase->id}: as linhas não somam o que ela custa");
            }
        }
    }

    /**
     * A conta provisória guarda só o que ainda espera decisão, e o banco só paga o que venceu sem resposta.
     */
    private function assertDisputesMatch(): void
    {
        $sum = fn (DisputeStatus $status): int => (int) DB::table('card_disputes')->where('status', $status->value)->sum('amount_cents');

        $this->assertSame($sum(DisputeStatus::Open), -$this->balanceOfAccount('disputes_provisional'), 'o crédito provisório não é o que está em contestação');
        $this->assertSame($sum(DisputeStatus::WonByTimeout), -$this->balanceOfAccount('dispute_losses'), 'o custo do banco não é o que venceu sem resposta');
        $this->assertSame(0, DB::table('card_disputes')->where('status', DisputeStatus::Open->value)->whereNotNull('result_transaction_id')->count(), 'contestação aberta com resultado');
    }

    /**
     * Só a que espera tem valor separado, e só a aprovada virou lançamento, com a chave do pedido.
     */
    private function assertReviewsMatch(): void
    {
        foreach (DB::table('fraud_reviews')->get() as $review) {
            $hold = DB::table('wallet_holds')->where('id', $review->wallet_hold_id)->first();
            $posted = DB::table('ledger_transactions')->where('idempotency_key', $review->request_key)->value('id');

            $this->assertSame($review->status === ReviewStatus::Denied->value, is_null($hold), "análise {$review->id}: só a recusada não separa valor");
            $this->assertSame($review->status === ReviewStatus::Pending->value, $hold?->status === 'active', "análise {$review->id}: a retenção não segue o estado");
            $this->assertSame((int) $review->amount_cents, (int) ($hold->amount_cents ?? $review->amount_cents), "análise {$review->id}: separou outro valor");
            $this->assertSame($review->status === ReviewStatus::Approved->value ? $review->result_transaction_id : null, $posted, "análise {$review->id}: o lançamento não é o do pedido");
        }
    }

    private function assertContestsMatch(): void
    {
        foreach (DB::table('pix_med_cases')->get() as $case) {
            $block = DB::table('account_blocks')->where('id', $case->account_block_id)->sole();
            $refund = DB::table('pix_refunds')->where('id', $case->pix_refund_id)->first();

            $this->assertSame($case->status === MedStatus::Analysing->value, $block->status === BlockStatus::Active->value, "contestação {$case->id}: o bloqueio não segue o estado");
            $this->assertSame((int) $case->refunded_cents, (int) $refund?->amount_cents, "contestação {$case->id}: devolveu outro valor");
            $this->assertLessThanOrEqual((int) $case->requested_cents, (int) $case->refunded_cents, "contestação {$case->id}: devolveu mais do que foi pedido");
        }
    }

    private function balanceOfAccount(string $code): int
    {
        return (int) DB::table('ledger_accounts')->where('code', $code)->value('balance_cents');
    }
}

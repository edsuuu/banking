<?php

declare(strict_types=1);

namespace App\Services\Cards;

use App\Domain\Audit\AuditAction;
use App\Domain\Cards\DisputeReason;
use App\Domain\Cards\DisputeStatus;
use App\Domain\Cards\InvoiceItemKind;
use App\Domain\Cards\PurchaseStatus;
use App\Domain\Ledger\Posting;
use App\Domain\Money;
use App\Exceptions\Cards\CardException;
use App\Exceptions\Wallet\WalletException;
use App\Models\Card;
use App\Models\CardDispute;
use App\Models\CardPurchase;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\OperatorDecision;
use App\Services\Bank\RecentConfirmation;
use App\Services\Ledger\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use JsonException;

/**
 * Compra contestada. O crédito provisório é um só, na fatura aberta: as parcelas da compra não mudam. A mesma coluna
 * returned_cents serve ao estorno da loja, e por isso os dois juntos nunca passam do valor da compra. O limite só volta
 * quando a pessoa ganha: até lá, used_cents continua contando o valor contestado.
 */
final readonly class CardDisputeService
{
    public function __construct(
        private LedgerService $ledger,
        private OperatorDecision $decision,
        private BusinessDate $businessDate,
        private AuditTrail $trail,
    ) {}

    /**
     * Por que esta compra não pode ser contestada, ou nulo quando pode.
     */
    public function refusal(CardPurchase $purchase): ?string
    {
        $protocol = CardDispute::query()->where('card_purchase_id', $purchase->id)->value('protocol');
        $days = config('cards.dispute.days');

        return match (true) {
            $purchase->status !== PurchaseStatus::Captured => $purchase->status->explanation(),
            ! is_null($protocol) => "Esta compra já foi contestada, no protocolo {$protocol}.",
            $purchase->refundableCents() === 0 => 'Esta compra já foi estornada inteira.',
            $this->businessDate->today()->greaterThan(CarbonImmutable::parse($purchase->captured_on)->addDays($days)) => "Já passou o prazo de {$days} dias para contestar esta compra.",
            default => null,
        };
    }

    /**
     * @throws JsonException
     * @throws WalletException
     */
    public function open(CardPurchase $purchase, DisputeReason $reason, int $cents, string $description, User $actor): CardDispute
    {
        $description = mb_trim($description);
        $maximum = config('cards.dispute.description_max');

        if (mb_strlen($description) > $maximum) {
            throw new CardException("O relato vai até {$maximum} caracteres.");
        }

        return DB::transaction(function () use ($purchase, $reason, $cents, $description, $actor): CardDispute {
            $card = Card::lock($purchase->card_id);
            $purchase = $purchase->refresh();
            $refusal = $this->refusal($purchase);

            if (! is_null($refusal)) {
                throw new CardException($refusal);
            }

            if ($cents < 1 || $cents > $purchase->refundableCents()) {
                throw new CardException('Conteste um valor até '.Money::label($purchase->refundableCents()).', que é o que resta desta compra.');
            }

            $memo = "Crédito provisório da compra em {$purchase->merchant_name}";
            $transaction = $this->ledger->post("card-dispute:{$purchase->id}:provisional", 'card_dispute_provisional', (new Posting)
                ->debit('disputes_provisional', $cents, $memo)
                ->credit($card->ledgerCode(), $cents, $memo));

            $this->moveReturned($purchase, $cents);
            $this->writeItem($card, $purchase, InvoiceItemKind::DisputeCredit, -$cents, "Crédito provisório de {$purchase->merchant_name}, em contestação", $transaction);

            $dispute = CardDispute::query()->create([
                'protocol' => $this->protocol(),
                'card_purchase_id' => $purchase->id,
                'reason' => $reason,
                'description' => $description === '' ? null : $description,
                'amount_cents' => $cents,
                'status' => DisputeStatus::Open,
                'due_on' => $this->businessDate->today()->addDays(config('cards.dispute.analysis_days')),
                'provisional_transaction_id' => $transaction->id,
            ]);
            $this->trail->record(AuditAction::DisputeOpened, $actor, $dispute, $card->wallet_id, $reason->label(), after: ['card_purchase_id' => $purchase->id, 'requested_cents' => $cents]);
            $this->log('[INFO] compra no cartão contestada', $dispute, $transaction);

            return $dispute;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * A loja paga: o crédito que a pessoa já tem vira definitivo.
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function accept(CardDispute $dispute, string $note, User $operator, RecentConfirmation $confirmation): void
    {
        $this->decision->assertNotParty($operator, $dispute->purchase->card->wallet);
        $this->finish($dispute, DisputeStatus::Won, $this->decision->note($note), $operator);
    }

    /**
     * @throws JsonException
     * @throws WalletException
     */
    public function reject(CardDispute $dispute, string $note, User $operator, RecentConfirmation $confirmation): void
    {
        $this->decision->assertNotParty($operator, $dispute->purchase->card->wallet);
        $this->finish($dispute, DisputeStatus::Lost, $this->decision->note($note), $operator);
    }

    /**
     * O banco não respondeu no prazo: o cliente fica com o crédito e o banco paga.
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function expire(CardDispute $dispute): void
    {
        $this->finish($dispute, DisputeStatus::WonByTimeout, 'prazo vencido', null);
    }

    /**
     * @throws JsonException
     * @throws WalletException
     */
    private function finish(CardDispute $dispute, DisputeStatus $status, string $note, ?User $actor): void
    {
        DB::transaction(function () use ($dispute, $status, $note, $actor): void {
            $card = Card::lock($dispute->purchase->card_id);
            $dispute->refresh();

            if ($dispute->status !== DisputeStatus::Open) {
                throw new CardException('Esta contestação já foi decidida.');
            }

            [$kind, $payer] = match ($status) {
                DisputeStatus::Lost => ['card_dispute_lost', $card->ledgerCode()],
                DisputeStatus::WonByTimeout => ['card_dispute_won', 'dispute_losses'],
                default => ['card_dispute_won', 'settlement'],
            };
            $memo = "Contestação {$dispute->protocol}: ".($status === DisputeStatus::Lost ? 'crédito provisório desfeito' : 'a favor do cliente');
            $transaction = $this->ledger->post("card-dispute:{$dispute->card_purchase_id}:result", $kind, (new Posting)
                ->debit($payer, $dispute->amount_cents, $memo)
                ->credit('disputes_provisional', $dispute->amount_cents, $memo),
                reversesId: $status === DisputeStatus::Lost ? $dispute->provisional_transaction_id : null);

            $updated = CardDispute::query()->whereKey($dispute->id)->where('status', DisputeStatus::Open)->update([
                'status' => $status,
                'result_transaction_id' => $transaction->id,
                'decided_by' => $actor?->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            if ($updated !== 1) {
                throw new CardException('Esta contestação já foi decidida.');
            }

            if ($status === DisputeStatus::Lost) {
                $this->moveReturned($dispute->purchase, -$dispute->amount_cents);
                $this->writeItem($card, $dispute->purchase, InvoiceItemKind::DisputeUndone, $dispute->amount_cents, "Crédito provisório desfeito, {$dispute->purchase->merchant_name}", $transaction);
            } else {
                Card::query()->whereKey($card->id)->decrement('used_cents', $dispute->amount_cents);
            }

            $dispute->refresh();
            $this->trail->record(AuditAction::DisputeDecided, $actor, $dispute, $card->wallet_id, $note, before: ['status' => DisputeStatus::Open->value], after: ['status' => $status->value, 'requested_cents' => $dispute->amount_cents]);
            $this->log('[INFO] contestação de compra decidida', $dispute, $transaction);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @throws CardException
     */
    private function moveReturned(CardPurchase $purchase, int $cents): void
    {
        $updated = CardPurchase::query()
            ->whereKey($purchase->id)
            ->whereRaw('returned_cents + ? between 0 and amount_cents', [$cents])
            ->increment('returned_cents', $cents);

        if ($updated !== 1) {
            throw new CardException('Esta compra mudou enquanto você decidia. Atualize a página.');
        }
    }

    private function writeItem(Card $card, CardPurchase $purchase, InvoiceItemKind $kind, int $cents, string $description, LedgerTransaction $transaction): void
    {
        $card->openInvoice()->items()->create([
            'card_purchase_id' => $purchase->id,
            'kind' => $kind,
            'amount_cents' => $cents,
            'description' => $description,
            'ledger_transaction_id' => $transaction->id,
            'posted_on' => $this->businessDate->today(),
        ]);
    }

    /**
     * Só letras depois da data: a trilha encobre sequência longa de números.
     */
    private function protocol(): string
    {
        return 'CTC-'.now()->format('ymd').'-'.Str::upper(Str::password(6, numbers: false, symbols: false));
    }

    private function log(string $message, CardDispute $dispute, LedgerTransaction $transaction): void
    {
        $context = [
            'card_dispute_id' => $dispute->id,
            'card_purchase_id' => $dispute->card_purchase_id,
            'ledger_transaction_id' => $transaction->id,
            'status' => $dispute->status->value,
            'reason' => $dispute->reason->value,
            'amount_cents' => $dispute->amount_cents,
        ];

        DB::afterCommit(fn () => Log::channel('cards')->info($message, $context));
    }
}

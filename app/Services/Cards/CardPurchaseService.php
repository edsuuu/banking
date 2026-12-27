<?php

declare(strict_types=1);

namespace App\Services\Cards;

use App\Domain\Audit\AuditAction;
use App\Domain\Cards\CardStatus;
use App\Domain\Cards\DeclineReason;
use App\Domain\Cards\InstallmentPlan;
use App\Domain\Cards\InvoiceItemKind;
use App\Domain\Cards\InvoiceStatus;
use App\Domain\Cards\PurchaseStatus;
use App\Domain\Fraud\FraudOperation;
use App\Domain\Ledger\Posting;
use App\Exceptions\Blocks\AccountBlockedException;
use App\Exceptions\Cards\CardException;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\WalletException;
use App\Models\Card;
use App\Models\CardPurchase;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Bank\BusinessDate;
use App\Services\Blocks\BlockGuard;
use App\Services\Fraud\FraudScreening;
use App\Services\Fraud\ScreenedOperation;
use App\Services\Ledger\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use JsonException;

final readonly class CardPurchaseService
{
    public function __construct(
        private LedgerService $ledger,
        private BusinessDate $businessDate,
        private BlockGuard $blockGuard,
        private FraudScreening $screening,
        private AuditTrail $trail,
    ) {}

    /**
     * Só reserva limite: nenhum lançamento. A recusa não é erro, é uma compra gravada como recusada, com o motivo. A loja
     * espera a resposta na hora: o que a triagem seguraria numa transferência, aqui é recusado.
     *
     * @throws CardException
     * @throws IdempotencyConflictException
     * @throws InvalidArgumentException
     * @throws JsonException
     */
    public function authorize(Card $card, string $merchantName, int $cents, int $installments, string $operationKey): CardPurchase
    {
        $operationKey = mb_trim($operationKey);

        if ($operationKey === '' || mb_strlen($operationKey) > 100) {
            throw new InvalidArgumentException('A compra precisa de uma chave de idempotência de até 100 caracteres.');
        }

        $this->assertPossible($cents, $installments);
        $data = ['merchant_name' => $merchantName, 'amount_cents' => $cents, 'installments' => $installments];

        return DB::transaction(function () use ($card, $data, $cents, $operationKey): CardPurchase {
            $card = Card::lock($card->id);
            $existing = $card->purchases()->where('request_key', $operationKey)->first();

            if (! is_null($existing)) {
                return $existing->only(array_keys($data)) === $data ? $existing : throw new IdempotencyConflictException($operationKey);
            }

            $operation = new ScreenedOperation($card->wallet, FraudOperation::CardPurchase, "card:{$card->id}:{$operationKey}", $cents, ['card_id' => $card->id, ...$data]);
            $declineReason = $this->declineReason($card);
            $suspicion = is_null($declineReason) ? $this->screening->suspicion($operation) : null;
            $declineReason ??= is_null($suspicion) ? $this->takeLimit($card, $cents) : DeclineReason::NotAuthorized;

            $purchase = $card->purchases()->create([
                ...$data,
                'request_key' => $operationKey,
                'status' => is_null($declineReason) ? PurchaseStatus::Authorized : PurchaseStatus::Declined,
                'decline_reason' => $declineReason,
                'authorized_on' => $this->businessDate->today(),
            ]);
            $this->log(is_null($declineReason) ? '[INFO] compra no cartão autorizada' : '[WARN] compra no cartão recusada', $purchase);

            if (! is_null($suspicion)) {
                $this->screening->deny($operation, $suspicion);
            }

            return $purchase;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Só devolve limite: vale com o cartão ou a conta bloqueados.
     *
     * @param  User|null  $holder  nulo quando foi a loja
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function cancel(CardPurchase $purchase, ?User $holder = null): CardPurchase
    {
        return $this->giveUp($purchase, PurchaseStatus::Cancelled, $holder);
    }

    /**
     * @throws JsonException
     * @throws WalletException
     */
    public function expire(CardPurchase $purchase): CardPurchase
    {
        return $this->giveUp($purchase, PurchaseStatus::Expired);
    }

    /**
     * A loja confirma: a compra vira dívida no livro-caixa e uma linha por parcela, a primeira na fatura aberta. O cartão
     * ou a conta bloqueados depois da autorização não impedem.
     *
     * @throws WalletException
     */
    public function capture(CardPurchase $purchase): CardPurchase
    {
        return DB::transaction(function () use ($purchase): CardPurchase {
            $card = Card::lock($purchase->card_id);
            $purchase = $purchase->refresh();

            if ($purchase->status === PurchaseStatus::Captured) {
                return $purchase;
            }

            $memo = "Compra em {$purchase->merchant_name}";
            $transaction = $this->ledger->post("card-purchase:{$purchase->id}:capture", 'card_purchase', (new Posting)
                ->debit($card->ledgerCode(), $purchase->amount_cents, $memo)
                ->credit('settlement', $purchase->amount_cents, $memo));

            $this->leaveAuthorized($purchase, PurchaseStatus::Captured, ['captured_on' => $this->businessDate->today(), 'capture_transaction_id' => $transaction->id]);
            $openInvoice = $card->openInvoice();

            foreach ($purchase->plan()->installments as $number => $cents) {
                $openInvoice->following($number - 1)->items()->create([
                    'card_purchase_id' => $purchase->id,
                    'installment_number' => $number,
                    'kind' => InvoiceItemKind::Installment,
                    'amount_cents' => $cents,
                    'description' => $purchase->merchant_name.($purchase->installments > 1 ? ", parcela {$number} de {$purchase->installments}" : ''),
                    'ledger_transaction_id' => $transaction->id,
                    'posted_on' => $this->businessDate->today(),
                ]);
            }

            return $purchase;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @throws JsonException
     * @throws WalletException
     */
    private function giveUp(CardPurchase $purchase, PurchaseStatus $status, ?User $holder = null): CardPurchase
    {
        return DB::transaction(function () use ($purchase, $status, $holder): CardPurchase {
            $card = Card::lock($purchase->card_id);
            $purchase = $purchase->refresh();

            if ($purchase->status === $status) {
                return $purchase;
            }

            $this->leaveAuthorized($purchase, $status);
            Card::query()->whereKey($card->id)->decrement('used_cents', $purchase->amount_cents);

            if ($status === PurchaseStatus::Cancelled) {
                $this->trail->record(AuditAction::PurchaseCancelled, $holder, $purchase, $card->wallet_id, after: [
                    'card_purchase_id' => $purchase->id,
                    'moved_cents' => $purchase->amount_cents,
                    'cancelled_by' => is_null($holder) ? 'store' : 'customer',
                ]);
            }

            return $purchase;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * A decisão mora no WHERE: de confirmar, cancelar e vencer ao mesmo tempo, uma só acontece.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws CardException
     */
    private function leaveAuthorized(CardPurchase $purchase, PurchaseStatus $status, array $values = []): void
    {
        $updated = CardPurchase::query()->whereKey($purchase->id)->where('status', PurchaseStatus::Authorized)->update(['status' => $status, ...$values]);
        $purchase->refresh();

        if ($updated !== 1) {
            throw new CardException($purchase->status->explanation());
        }

        $this->log('[INFO] compra no cartão mudou de estado', $purchase);
    }

    /**
     * @throws CardException
     */
    private function assertPossible(int $cents, int $installments): void
    {
        $maximum = config('cards.maximum_installments');

        if ($installments < 1 || $installments > $maximum) {
            throw new CardException("A compra vai de 1 a {$maximum} parcelas.");
        }

        try {
            new InstallmentPlan($cents, $installments);
        } catch (InvalidArgumentException $exception) {
            Log::channel('cards')->info('[INFO] compra com parcela sem centavo', ['amount_cents' => $cents, 'installments' => $installments, 'message' => $exception->getMessage()]);

            throw new CardException($exception->getMessage());
        }
    }

    /**
     * A conta do cliente é travada antes de ler os bloqueios dela: quem bloqueia segura a mesma trava.
     */
    private function declineReason(Card $card): ?DeclineReason
    {
        LedgerAccount::query()->where('code', "customer:{$card->wallet_id}")->lockForUpdate()->value('id');

        try {
            $this->blockGuard->assertAllows($card->wallet_id, 'card_purchase');
        } catch (AccountBlockedException $exception) {
            Log::channel('cards')->info('[INFO] compra em conta bloqueada', ['card_id' => $card->id, 'message' => $exception->getMessage()]);

            return DeclineReason::AccountBlocked;
        }

        return match (true) {
            $card->status === CardStatus::Blocked => DeclineReason::CardBlocked,
            $card->invoices()->where('status', InvoiceStatus::Overdue)->exists() => DeclineReason::OverdueInvoice,
            default => null,
        };
    }

    private function takeLimit(Card $card, int $cents): ?DeclineReason
    {
        $updated = Card::query()
            ->whereKey($card->id)
            ->where('status', CardStatus::Active)
            ->whereRaw('used_cents + ? <= limit_cents', [$cents])
            ->increment('used_cents', $cents);

        return $updated === 1 ? null : DeclineReason::Limit;
    }

    private function log(string $message, CardPurchase $purchase): void
    {
        $context = [
            'card_purchase_id' => $purchase->id,
            'card_id' => $purchase->card_id,
            'status' => $purchase->status->value,
            'decline_reason' => $purchase->decline_reason?->value,
            'amount_cents' => $purchase->amount_cents,
        ];

        DB::afterCommit(fn () => Log::channel('cards')->log($purchase->status === PurchaseStatus::Declined ? 'warning' : 'info', $message, $context));
    }
}

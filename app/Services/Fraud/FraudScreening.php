<?php

declare(strict_types=1);

namespace App\Services\Fraud;

use App\Domain\Audit\AuditAction;
use App\Domain\Cards\PurchaseStatus;
use App\Domain\Fraud\FraudAssessment;
use App\Domain\Fraud\FraudDecision;
use App\Domain\Fraud\FraudOperation;
use App\Domain\Fraud\FraudSignals;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Pix\MedStatus;
use App\Exceptions\Fraud\OperationDeniedException;
use App\Exceptions\Fraud\OperationHeldException;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\WalletException;
use App\Models\AuditEvent;
use App\Models\CardPurchase;
use App\Models\FraudReview;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Audit\AuditTrail;
use App\Services\Bank\BusinessDate;
use App\Services\Blocks\BlockGuard;
use App\Services\Ledger\LedgerService;
use App\Services\Pix\PixLimitService;
use App\Services\Wallet\Contracts\BalanceServiceInterface;
use App\Services\Wallet\Contracts\HoldServiceInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;

final readonly class FraudScreening
{
    private const array OUTFLOW_KINDS = [FraudOperation::Transfer->value, FraudOperation::Pix->value];

    private const array CREDENTIAL_CHANGES = [AuditAction::PasswordChanged, AuditAction::PasswordReset, AuditAction::TwoFactorEnabled, AuditAction::TwoFactorDisabled, AuditAction::TwoFactorReplaced, AuditAction::RecoveryCodesReplaced];

    public function __construct(
        private LedgerService $ledger,
        private BlockGuard $blockGuard,
        private HoldServiceInterface $holdService,
        private BalanceServiceInterface $balanceService,
        private PixLimitService $pixLimits,
        private BusinessDate $businessDate,
        private AuditTrail $trail,
    ) {}

    /**
     * Executa, segura ou recusa. As contas são travadas antes de medir: os envios da mesma conta passam um por vez, e
     * cada um conta os anteriores.
     *
     * A exceção só sobe depois de a transação gravar: a análise e o evento ficam, mesmo com a operação recusada.
     *
     * @template T
     *
     * @param  Closure(): T  $execute
     * @param  Closure(): void  $consumeLimit
     * @return T
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function run(ScreenedOperation $operation, Closure $execute, Closure $consumeLimit): mixed
    {
        if (! $operation->isPossible() || (! config('fraud.screening') && is_null($this->reviewOf($operation)))) {
            return $execute();
        }

        $result = DB::transaction(function () use ($operation, $execute, $consumeLimit): mixed {
            $this->lockAccounts($operation);
            $review = $this->reviewOf($operation);

            if (! is_null($review)) {
                $this->assertSameRequest($review, $operation);

                return $review->status === ReviewStatus::Approved ? $execute() : $review;
            }

            if (! $this->isNewAndAffordable($operation)) {
                return $execute();
            }

            $this->blockGuard->assertAllows($operation->wallet->id, $operation->operation->value);
            $assessment = $this->suspicion($operation);

            return match ($assessment?->decision) {
                FraudDecision::Hold => $this->hold($operation, $assessment, $consumeLimit),
                FraudDecision::Deny => $this->deny($operation, $assessment),
                default => $execute(),
            };
        }, LedgerService::DEADLOCK_ATTEMPTS);

        return $result instanceof FraudReview ? throw $this->answer($result) : $result;
    }

    /**
     * Nulo quando a triagem está desligada ou deixa seguir. Quem chama já travou a conta do cliente.
     */
    public function suspicion(ScreenedOperation $operation): ?FraudAssessment
    {
        if (! config('fraud.screening')) {
            return null;
        }

        $assessment = FraudAssessment::of($this->signals($operation), config('fraud'));

        if ($assessment->decision !== FraudDecision::Release) {
            return $assessment;
        }

        $this->log('info', '[INFO] operação liberada pela triagem', $operation, $assessment);

        return null;
    }

    /**
     * Para o pedido que nem chega à triagem na segunda vez, como o Pix cuja chave mudou de dono enquanto ele esperava.
     * O aprovado já saiu: quem responde é o lançamento dele.
     *
     * @throws WalletException
     */
    public function assertNotReviewed(Wallet $wallet, string $requestKey): void
    {
        $review = FraudReview::query()->where('wallet_id', $wallet->id)->where('request_key', mb_trim($requestKey))
            ->where('status', '!=', ReviewStatus::Approved)->first();

        if (! is_null($review)) {
            throw $this->answer($review);
        }
    }

    /**
     * Grava na trilha: é o último passo da transação de quem chama.
     *
     * @throws JsonException
     */
    public function deny(ScreenedOperation $operation, FraudAssessment $assessment): FraudReview
    {
        $review = $this->create($operation, $assessment, ReviewStatus::Denied);
        $this->record(AuditAction::FraudDenied, $review);
        $this->log('warning', '[WARN] operação recusada pela triagem', $operation, $assessment, $review);

        return $review;
    }

    /**
     * @param  Closure(): void  $consumeLimit
     *
     * @throws JsonException
     * @throws WalletException
     */
    private function hold(ScreenedOperation $operation, FraudAssessment $assessment, Closure $consumeLimit): FraudReview
    {
        $review = $this->create($operation, $assessment, ReviewStatus::Pending);
        $hold = $this->holdService->createHold($operation->wallet, $operation->cents, "{$operation->operation->label()} em conferência", "fraud-review:{$review->id}");
        $consumeLimit();
        $review->update(['wallet_hold_id' => $hold->id]);
        $this->record(AuditAction::FraudHeld, $review);
        $this->log('warning', '[WARN] operação segurada para análise', $operation, $assessment, $review, ['ledger_transaction_id' => $hold->ledger_transaction_id]);

        return $review;
    }

    private function create(ScreenedOperation $operation, FraudAssessment $assessment, ReviewStatus $status): FraudReview
    {
        return FraudReview::query()->create([
            'wallet_id' => $operation->wallet->id,
            'request_key' => $operation->requestKey,
            'operation' => $operation->operation,
            'amount_cents' => $operation->cents,
            'payload' => $operation->payload,
            'score' => $assessment->score,
            'hits' => $assessment->hits,
            'status' => $status,
            'expires_on' => $status === ReviewStatus::Pending ? $this->businessDate->today()->addDays(config('fraud.hold_days')) : null,
        ]);
    }

    private function reviewOf(ScreenedOperation $operation): ?FraudReview
    {
        return FraudReview::query()->where('wallet_id', $operation->wallet->id)->where('request_key', $operation->requestKey)->first();
    }

    /**
     * @throws IdempotencyConflictException
     */
    private function assertSameRequest(FraudReview $review, ScreenedOperation $operation): void
    {
        if ([$review->operation, $review->amount_cents, $review->payload] !== [$operation->operation, $operation->cents, $operation->payload]) {
            $this->log('warning', '[WARN] chave de uma operação analisada reusada com outros dados', $operation);

            throw new IdempotencyConflictException($operation->requestKey);
        }
    }

    /**
     * Pedido já lançado ou sem saldo não é avaliado: o livro-caixa devolve o original ou recusa com a frase dele.
     */
    private function isNewAndAffordable(ScreenedOperation $operation): bool
    {
        return LedgerTransaction::query()->where('idempotency_key', $operation->requestKey)->doesntExist()
            && $this->balanceService->getAvailableBalance($operation->wallet) >= $operation->cents;
    }

    private function lockAccounts(ScreenedOperation $operation): void
    {
        $this->ledger->lockAccounts(LedgerAccount::query()
            ->whereIn('code', ["customer:{$operation->wallet->id}", "held:{$operation->wallet->id}", 'customer:'.($operation->payload['to_wallet_id'] ?? 0)])
            ->oldest('id')
            ->pluck('id'));
    }

    private function signals(ScreenedOperation $operation): FraudSignals
    {
        $walletId = $operation->wallet->id;
        $destinationId = $operation->payload['to_wallet_id'] ?? null;
        $since = $this->businessDate->today()->subDays(config('fraud.unusual_amount.days'))->toDateString();
        $habit = $this->outflows($walletId)->whereRelation('transaction', 'business_date', '>=', $since);
        $purchases = $this->purchases($walletId)->where('authorized_on', '>=', $since);

        return new FraudSignals(
            amountCents: $operation->cents,
            habitCount: (clone $habit)->count() + (clone $purchases)->count(),
            habitCents: (int) $purchases->sum('amount_cents') - (int) $habit->sum('amount_cents'),
            recentOutflows: $this->recentOutflows($walletId) + 1,
            isNewDestination: $this->isNewDestination($operation),
            isNight: $this->pixLimits->isNight(),
            hasRecentCredentialChange: $this->hasRecentCredentialChange($operation),
            isFlaggedDestination: ! is_null($destinationId)
                && PixMedCase::query()->where('receiver_wallet_id', $destinationId)->whereIn('status', MedStatus::ACCEPTED)->exists(),
        );
    }

    /**
     * Conta a hora do pedido, e não a da aprovação: o que o operador aprova agora foi pedido antes.
     */
    private function recentOutflows(int $walletId): int
    {
        $since = now()->subMinutes(config('fraud.velocity.minutes'));
        $approved = FraudReview::query()->select('result_transaction_id')->where('wallet_id', $walletId)->whereNotNull('result_transaction_id');

        return $this->outflows($walletId)
            ->whereHas('transaction', fn (Builder $transaction): Builder => $transaction->where('created_at', '>=', $since)->whereNotIn('id', $approved))
            ->count()
            + FraudReview::query()->where('wallet_id', $walletId)->where('status', '!=', ReviewStatus::Denied)->where('created_at', '>=', $since)->count()
            + $this->purchases($walletId)->where('created_at', '>=', $since)->count();
    }

    /**
     * @return Builder<LedgerEntry>
     */
    private function outflows(int $walletId): Builder
    {
        return LedgerEntry::query()
            ->where('amount_cents', '<', 0)
            ->whereRelation('account', 'code', "customer:{$walletId}")
            ->whereHas('transaction', fn (Builder $transaction): Builder => $transaction->whereIn('kind', self::OUTFLOW_KINDS));
    }

    /**
     * @return Builder<CardPurchase>
     */
    private function purchases(int $walletId): Builder
    {
        return CardPurchase::query()->whereRelation('card', 'wallet_id', $walletId)->whereIn('status', [PurchaseStatus::Authorized, PurchaseStatus::Captured]);
    }

    /**
     * Compra no cartão não tem conta nem chave de destino: a loja é só um nome.
     */
    private function isNewDestination(ScreenedOperation $operation): bool
    {
        $externalKey = $operation->payload['external_key'] ?? null;
        $destinationId = $operation->payload['to_wallet_id'] ?? null;

        return match (true) {
            ! is_null($externalKey) => PixPayment::query()->where('payer_wallet_id', $operation->wallet->id)->where('key', $externalKey)->doesntExist(),
            ! is_null($destinationId) => $this->outflows($operation->wallet->id)
                ->whereHas('transaction.entries', fn (Builder $entry): Builder => $entry->where('amount_cents', '>', 0)->whereRelation('account', 'code', "customer:{$destinationId}"))
                ->doesntExist(),
            default => false,
        };
    }

    private function hasRecentCredentialChange(ScreenedOperation $operation): bool
    {
        $holders = User::query()->select('id')->where('business_id', $operation->wallet->business_id);

        return AuditEvent::query()
            ->whereIn('event', self::CREDENTIAL_CHANGES)
            ->where('subject_type', 'user')
            ->whereIn('subject_id', $holders)
            ->where('occurred_at', '>=', now('UTC')->subHours(config('fraud.credential_change_hours'))->format('Y-m-d\TH:i:s.u\Z'))
            ->exists();
    }

    private function answer(FraudReview $review): OperationHeldException|OperationDeniedException
    {
        return $review->status === ReviewStatus::Pending
            ? new OperationHeldException((string) $review->expires_on?->format('d/m/Y'))
            : new OperationDeniedException(hasReturned: $review->status !== ReviewStatus::Denied);
    }

    /**
     * @throws JsonException
     */
    private function record(AuditAction $action, FraudReview $review): void
    {
        $this->trail->record($action, null, $review, $review->wallet_id, after: [
            'operation' => $review->operation->value,
            'moved_cents' => $review->amount_cents,
            'score' => $review->score,
            'rules' => implode(', ', array_keys($review->hits)),
        ]);
    }

    /**
     * @param  array<string, int|null>  $context
     */
    private function log(string $level, string $message, ScreenedOperation $operation, ?FraudAssessment $assessment = null, ?FraudReview $review = null, array $context = []): void
    {
        $context = [
            'fraud_review_id' => $review?->id,
            'wallet_id' => $operation->wallet->id,
            'operation' => $operation->operation->value,
            'amount_cents' => $operation->cents,
            'score' => $assessment?->score,
            'rules' => array_keys($assessment->hits ?? []),
            ...$context,
        ];

        DB::afterCommit(fn () => Log::channel('fraud')->log($level, $message, $context));
    }
}

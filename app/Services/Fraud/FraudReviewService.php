<?php

declare(strict_types=1);

namespace App\Services\Fraud;

use App\Domain\Audit\AuditAction;
use App\Domain\Fraud\FraudOperation;
use App\Domain\Fraud\ReviewStatus;
use App\Exceptions\Blocks\AccountBlockedException;
use App\Exceptions\Wallet\WalletException;
use App\Models\FraudReview;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Models\WalletHold;
use App\Services\Audit\AuditTrail;
use App\Services\Bank\OperatorDecision;
use App\Services\Bank\RecentConfirmation;
use App\Services\Blocks\AccountBlockService;
use App\Services\Ledger\LedgerService;
use App\Services\Pix\PixPaymentService;
use App\Services\Wallet\Contracts\HoldServiceInterface;
use App\Services\Wallet\Operations\TransferService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;

final readonly class FraudReviewService
{
    public function __construct(
        private LedgerService $ledger,
        private HoldServiceInterface $holdService,
        private TransferService $transfers,
        private PixPaymentService $pixPayments,
        private AccountBlockService $blocks,
        private OperatorDecision $decision,
        private AuditTrail $trail,
    ) {}

    /**
     * Devolve o valor e executa a operação na mesma transação: se o envio não couber mais, nada muda e ela segue esperando.
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function approve(FraudReview $review, string $note, User $operator, RecentConfirmation $confirmation): void
    {
        $this->decision->assertNotParty($operator, $review->wallet, $review->destination());
        $note = $this->decision->note($note);

        try {
            DB::transaction(function () use ($review, $note, $operator): void {
                $this->leavePending($review, ReviewStatus::Approved, $note, $operator);

                $transactionId = $review->operation === FraudOperation::Pix
                    ? $this->pixPayments->resume($review)->ledger_transaction_id
                    : $this->transfers->resume($review)->id;

                $review->forceFill(['result_transaction_id' => $transactionId])->save();
                $this->record(AuditAction::FraudApproved, $review, $operator);
            }, LedgerService::DEADLOCK_ATTEMPTS);
        } catch (AccountBlockedException $exception) {
            Log::channel('fraud')->warning('[WARN] aprovação recusada: a conta foi bloqueada', ['fraud_review_id' => $review->id, 'wallet_id' => $review->wallet_id, 'message' => $exception->getMessage()]);

            throw new WalletException('A conta está bloqueada. Esta operação só pode ser rejeitada.');
        }
    }

    /**
     * @throws JsonException
     * @throws WalletException
     */
    public function reject(FraudReview $review, string $note, User $operator, RecentConfirmation $confirmation): void
    {
        $this->decision->assertNotParty($operator, $review->wallet, $review->destination());
        $this->giveBack($review, ReviewStatus::Rejected, $this->decision->note($note), $operator);
    }

    /**
     * Sem resposta no prazo, o dinheiro volta. Nunca aprova sozinha.
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function expire(FraudReview $review): void
    {
        $this->giveBack($review, ReviewStatus::Expired, 'prazo vencido', null);
    }

    /**
     * O que volta pode ser do bloqueio de valor que esperava saldo: ele separa antes de a pessoa usar.
     *
     * @throws JsonException
     * @throws WalletException
     */
    private function giveBack(FraudReview $review, ReviewStatus $status, string $note, ?User $operator): void
    {
        DB::transaction(function () use ($review, $status, $note, $operator): void {
            $this->leavePending($review, $status, $note, $operator);
            $this->blocks->captureMissing($review->wallet);
            $this->record($status === ReviewStatus::Expired ? AuditAction::FraudExpired : AuditAction::FraudRejected, $review, $operator);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * A decisão mora no WHERE: de dois operadores juntos, ou do operador com a rotina, um só decide.
     *
     * @throws WalletException
     */
    private function leavePending(FraudReview $review, ReviewStatus $status, string $note, ?User $operator): void
    {
        $updated = FraudReview::query()->whereKey($review->id)->where('status', ReviewStatus::Pending)->update([
            'status' => $status,
            'decided_by' => $operator?->id,
            'decided_at' => now(),
            'decision_note' => $note,
        ]);
        $review->refresh();

        if ($updated !== 1) {
            throw new WalletException('Este caso já foi decidido.');
        }

        $this->ledger->lockAccounts(LedgerAccount::query()
            ->whereIn('code', ["customer:{$review->wallet_id}", "held:{$review->wallet_id}", 'customer:'.($review->payload['to_wallet_id'] ?? 0)])
            ->oldest('id')
            ->pluck('id'));
        $this->holdService->releaseHold(WalletHold::query()->findOrFail($review->wallet_hold_id));
    }

    /**
     * @throws JsonException
     */
    private function record(AuditAction $action, FraudReview $review, ?User $operator): void
    {
        $this->trail->record($action, $operator, $review, $review->wallet_id, $review->decision_note,
            before: ['status' => ReviewStatus::Pending->value],
            after: ['status' => $review->status->value, 'moved_cents' => $review->amount_cents],
        );

        DB::afterCommit(fn () => Log::channel('fraud')->info('[INFO] operação em conferência decidida', [
            'fraud_review_id' => $review->id,
            'wallet_id' => $review->wallet_id,
            'operation' => $review->operation->value,
            'amount_cents' => $review->amount_cents,
            'status' => $review->status->value,
            'ledger_transaction_id' => $review->result_transaction_id,
        ]));
    }
}

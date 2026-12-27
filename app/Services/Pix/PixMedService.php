<?php

declare(strict_types=1);

namespace App\Services\Pix;

use App\Domain\Audit\AuditAction;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Pix\MedSituation;
use App\Domain\Pix\MedStatus;
use App\Exceptions\Wallet\WalletException;
use App\Models\FraudReview;
use App\Models\LedgerAccount;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Audit\AuditTrail;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\OperatorDecision;
use App\Services\Bank\RecentConfirmation;
use App\Services\Blocks\AccountBlockService;
use App\Services\Ledger\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use JsonException;

/**
 * Pix contestado por golpe. O banco nunca paga do próprio bolso: devolve só o que conseguiu separar de quem recebeu.
 */
final readonly class PixMedService
{
    public function __construct(
        private LedgerService $ledger,
        private AccountBlockService $blocks,
        private PixRefundService $refunds,
        private OperatorDecision $decision,
        private BusinessDate $businessDate,
        private AuditTrail $trail,
    ) {}

    /**
     * Por que este Pix não pode ser contestado, ou nulo quando pode.
     */
    public function refusal(Wallet $wallet, PixPayment $payment): ?string
    {
        $protocol = PixMedCase::query()->where('pix_payment_id', $payment->id)->value('protocol');
        $days = config('pix.contest.days');

        return match (true) {
            $payment->payer_wallet_id !== $wallet->id => 'Só quem pagou o Pix pode contestar.',
            is_null($payment->receiver_wallet_id) => 'O dinheiro foi para outro banco. Aqui só dá para contestar um Pix entre contas deste banco.',
            ! is_null($protocol) => "Este Pix já foi contestado, no protocolo {$protocol}.",
            $payment->refundableCents() <= 0 => 'Este Pix já foi devolvido por inteiro.',
            $this->businessDate->today()->greaterThan(CarbonImmutable::parse($payment->transaction->business_date)->addDays($days)) => "Já passou o prazo de {$days} dias para contestar este Pix.",
            default => null,
        };
    }

    /**
     * Separa na hora o que houver na conta de quem recebeu. A trava dela põe em fila a devolução e uma segunda contestação.
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function open(Wallet $payer, PixPayment $payment, MedSituation $situation, string $description, User $actor): PixMedCase
    {
        $description = $this->description($situation, $description);

        return DB::transaction(function () use ($payer, $payment, $situation, $description, $actor): PixMedCase {
            $this->lockAccounts($payment->receiver_wallet_id);
            $payment->refresh();
            $refusal = $this->refusal($payer, $payment);

            if (! is_null($refusal)) {
                throw new WalletException($refusal);
            }

            $case = PixMedCase::query()->create([
                'protocol' => $this->protocol(),
                'pix_payment_id' => $payment->id,
                'payer_wallet_id' => $payer->id,
                'receiver_wallet_id' => $payment->receiver_wallet_id,
                'situation' => $situation,
                'description' => $description,
                'requested_cents' => $payment->refundableCents(),
                'status' => MedStatus::Analysing,
                'analysis_due_on' => $this->businessDate->today()->addDays(config('pix.contest.analysis_days')),
            ]);
            $block = $this->blocks->openForCase($case, $case->receiver, 'contested_pix', "Pix contestado, protocolo {$case->protocol}", $case->requested_cents);
            $case->update(['account_block_id' => $block->id]);

            $this->trail->record(AuditAction::MedOpened, $actor, $case, $payer->id, after: [
                'pix_payment_id' => $payment->id,
                'requested_cents' => $case->requested_cents,
                'held_cents' => $block->heldCents(),
            ]);
            $this->log('[INFO] Pix contestado', $case);

            return $case;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Rejeitada ou vencida, a operação em conferência de quem recebeu devolve o valor para o caso. Encerrar antes disso
     * deixaria o dinheiro do golpe livre depois.
     */
    public function isWaitingForReview(PixMedCase $case): bool
    {
        return (int) $case->block?->pending_cents > 0
            && FraudReview::query()->where('wallet_id', $case->receiver_wallet_id)->where('status', ReviewStatus::Pending)->exists();
    }

    /**
     * Devolve o que estiver separado, contando o que entrou até agora.
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function accept(PixMedCase $case, string $note, User $operator, RecentConfirmation $confirmation): void
    {
        $this->decision->assertNotParty($operator, $case->payer, $case->receiver);
        $note = $this->decision->note($note);

        DB::transaction(function () use ($case, $note, $operator, $confirmation): void {
            $this->lockCase($case);
            $this->blocks->captureMissing($case->receiver);
            $heldCents = (int) $case->block?->refresh()->heldCents();

            if ($this->isWaitingForReview($case)) {
                throw new WalletException('Quem recebeu tem uma operação em conferência. Decida essa operação antes de aceitar.');
            }

            $this->finish($case, match (true) {
                $heldCents >= $case->requested_cents => MedStatus::Refunded,
                $heldCents > 0 => MedStatus::PartiallyRefunded,
                default => MedStatus::NoBalance,
            }, $note, $operator, $heldCents);

            if ($heldCents > 0) {
                $refund = $this->refunds->refund($case->receiver, $case->payment, $heldCents, "med-{$case->id}", $confirmation, 'Contestação aceita pelo banco');
                $case->forceFill(['pix_refund_id' => $refund->id])->save();
            }

            $this->record(AuditAction::MedDecided, $case, $heldCents, $operator, $note);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @throws JsonException
     * @throws WalletException
     */
    public function reject(PixMedCase $case, string $note, User $operator, RecentConfirmation $confirmation): void
    {
        $this->decision->assertNotParty($operator, $case->payer, $case->receiver);
        $this->giveBack($case, MedStatus::Rejected, AuditAction::MedDecided, $this->decision->note($note), $operator);
    }

    /**
     * @throws JsonException
     * @throws WalletException
     */
    public function cancel(Wallet $payer, PixMedCase $case, User $actor): void
    {
        if ($case->payer_wallet_id !== $payer->id) {
            throw new WalletException('Só quem contestou pode desistir.');
        }

        $this->giveBack($case, MedStatus::Cancelled, AuditAction::MedCancelled, 'desistência de quem pagou', $actor);
    }

    /**
     * O banco não respondeu no prazo: quem recebeu volta a usar o dinheiro.
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function expire(PixMedCase $case): void
    {
        $this->giveBack($case, MedStatus::Expired, AuditAction::MedDecided, 'prazo vencido', null);
    }

    /**
     * O que volta pode ser de outro bloqueio de valor que esperava saldo: ele separa antes de a pessoa usar.
     *
     * @throws JsonException
     * @throws WalletException
     */
    private function giveBack(PixMedCase $case, MedStatus $status, AuditAction $action, string $note, ?User $actor): void
    {
        DB::transaction(function () use ($case, $status, $action, $note, $actor): void {
            $this->lockCase($case);
            $heldCents = (int) $case->block?->heldCents();
            $this->finish($case, $status, $note, $actor);
            $this->blocks->captureMissing($case->receiver);
            $this->record($action, $case, $heldCents, $actor, $note);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Encerra o caso antes do bloqueio e da devolução: enquanto ele está em análise, ninguém devolve o Pix.
     *
     * @throws WalletException
     */
    private function finish(PixMedCase $case, MedStatus $status, string $note, ?User $actor, int $refundedCents = 0): void
    {
        $block = $case->block;
        $updated = PixMedCase::query()->whereKey($case->id)->where('status', MedStatus::Analysing)->update([
            'status' => $status,
            'refunded_cents' => $refundedCents,
            'decided_by' => $actor?->id,
            'decided_at' => now(),
            'decision_note' => $note,
        ]);

        if ($updated !== 1 || is_null($block)) {
            throw new WalletException('Este caso já foi decidido.');
        }

        $case->refresh();
        $this->blocks->close($block, "{$status->label()}, protocolo {$case->protocol}", $actor);
    }

    private function lockCase(PixMedCase $case): void
    {
        PixMedCase::query()->whereKey($case->id)->lockForUpdate()->value('id');
        $this->lockAccounts($case->receiver_wallet_id, $case->payer_wallet_id);
        $case->refresh();
    }

    private function lockAccounts(?int $receiverWalletId, ?int $payerWalletId = null): void
    {
        $this->ledger->lockAccounts(LedgerAccount::query()
            ->whereIn('code', ["customer:{$receiverWalletId}", "held:{$receiverWalletId}", "customer:{$payerWalletId}"])
            ->oldest('id')
            ->pluck('id'));
    }

    /**
     * @throws WalletException
     */
    private function description(MedSituation $situation, string $description): ?string
    {
        $description = mb_trim($description);
        $maximum = config('pix.contest.description_max');

        if ($description === '' && $situation === MedSituation::Other) {
            throw new WalletException('Conte o que aconteceu.');
        }

        if (mb_strlen($description) > $maximum) {
            throw new WalletException("O relato vai até {$maximum} caracteres.");
        }

        return $description === '' ? null : $description;
    }

    /**
     * Só letras depois da data: a trilha encobre sequência longa de números.
     */
    private function protocol(): string
    {
        return 'MED-'.now()->format('ymd').'-'.Str::upper(Str::password(6, numbers: false, symbols: false));
    }

    /**
     * @throws JsonException
     */
    private function record(AuditAction $action, PixMedCase $case, int $heldCents, ?User $actor, string $note): void
    {
        $this->trail->record($action, $actor, $case, $case->payer_wallet_id, $note,
            before: ['status' => MedStatus::Analysing->value, 'held_cents' => $heldCents],
            after: ['status' => $case->status->value, 'refunded_cents' => $case->refunded_cents],
        );
        $this->log('[INFO] contestação de Pix encerrada', $case);
    }

    private function log(string $message, PixMedCase $case): void
    {
        DB::afterCommit(fn () => Log::channel('fraud')->info($message, [
            'pix_med_case_id' => $case->id,
            'pix_payment_id' => $case->pix_payment_id,
            'wallet_id' => $case->payer_wallet_id,
            'status' => $case->status->value,
            'requested_cents' => $case->requested_cents,
            'refunded_cents' => $case->refunded_cents,
        ]));
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Blocks;

use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\BlockStatus;
use App\Domain\Blocks\BlockType;
use App\Domain\Ledger\AccountKind;
use App\Domain\Money;
use App\Exceptions\Blocks\BlockException;
use App\Exceptions\Wallet\WalletException;
use App\Models\AccountBlock;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Audit\AuditTrail;
use App\Services\Bank\OperatorDecision;
use App\Services\Bank\RecentConfirmation;
use App\Services\Ledger\LedgerService;
use App\Services\Wallet\Contracts\BalanceServiceInterface;
use App\Services\Wallet\Contracts\HoldServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use JsonException;

final readonly class AccountBlockService
{
    public function __construct(
        private LedgerService $ledger,
        private HoldServiceInterface $holdService,
        private BalanceServiceInterface $balanceService,
        private AuditTrail $trail,
        private OperatorDecision $decision,
    ) {}

    /**
     * O bloqueio de valor separa o que há na hora. O que faltar fica em pending_cents e é separado depois.
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function block(
        Wallet $wallet,
        BlockType $type,
        string $reasonCode,
        string $note,
        ?int $amountCents,
        User $operator,
        RecentConfirmation $confirmation
    ): AccountBlock {
        $this->decision->assertNotParty($operator, $wallet);
        $note = $this->decision->note($note);

        if (! array_key_exists($reasonCode, config('blocks.reasons'))) {
            throw new BlockException('Escolha o motivo que a pessoa vai ler.');
        }

        if (($type === BlockType::Amount) === is_null($amountCents) || (! is_null($amountCents) && ($amountCents < 1 || $amountCents > Money::MAX_CENTS))) {
            throw new BlockException('O bloqueio de valor precisa de um valor maior que zero, e só ele tem valor.');
        }

        return DB::transaction(function () use ($wallet, $type, $reasonCode, $note, $amountCents, $operator): AccountBlock {
            $this->lock($wallet->id);

            $block = AccountBlock::query()->create([
                'wallet_id' => $wallet->id,
                'type' => $type,
                'status' => BlockStatus::Active,
                'reason_code' => $reasonCode,
                'internal_note' => $note,
                'amount_cents' => $amountCents,
                'pending_cents' => $amountCents ?? 0,
                'created_by' => $operator->id,
            ]);
            $this->hold($block);

            $this->trail->record(AuditAction::BlockCreated, $operator, $block, $wallet->id, $note, after: [
                'type' => $type->value,
                'reason_code' => $reasonCode,
                'amount_cents' => $amountCents,
                'held_cents' => $block->heldCents(),
            ]);
            $this->log('[INFO] conta bloqueada', $block);

            return $block;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @throws JsonException
     * @throws WalletException
     */
    public function release(AccountBlock $block, string $note, User $operator, RecentConfirmation $confirmation): void
    {
        $this->decision->assertNotParty($operator, $block->wallet);
        $note = $this->decision->note($note);

        if (! is_null($block->origin_type)) {
            throw new BlockException('Este bloqueio nasceu de um caso. Ele sai pelo resultado do caso, não por aqui.');
        }

        DB::transaction(function () use ($block, $note, $operator): void {
            $this->lock($block->wallet_id);
            $heldCents = $this->close($block, $note, $operator);

            $this->trail->record(AuditAction::BlockReleased, $operator, $block, $block->wallet_id, $note,
                before: ['status' => BlockStatus::Active->value, 'held_cents' => $heldCents],
                after: ['status' => BlockStatus::Released->value, 'held_cents' => 0],
            );
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Bloqueio de valor que nasce de um caso. Quem chama já travou as contas da carteira e grava o evento do caso, que é
     * o último passo da transação dele.
     *
     * @throws WalletException
     */
    public function openForCase(Model $case, Wallet $wallet, string $reasonCode, string $note, int $amountCents): AccountBlock
    {
        $block = AccountBlock::query()->create([
            'wallet_id' => $wallet->id,
            'type' => BlockType::Amount,
            'status' => BlockStatus::Active,
            'reason_code' => $reasonCode,
            'internal_note' => $note,
            'amount_cents' => $amountCents,
            'pending_cents' => $amountCents,
            'origin_type' => Str::snake(class_basename($case)),
            'origin_id' => $case->getKey(),
        ]);
        $this->hold($block);
        $this->log('[INFO] conta bloqueada por um caso', $block);

        return $block;
    }

    /**
     * O fim do bloqueio, nas mesmas condições de openForCase(). Devolve o que estava separado e voltou para o saldo.
     *
     * @throws WalletException
     */
    public function close(AccountBlock $block, string $note, ?User $operator): int
    {
        $updated = AccountBlock::query()->whereKey($block->id)->where('status', BlockStatus::Active)->update([
            'status' => BlockStatus::Released,
            'released_by' => $operator?->id,
            'released_at' => now(),
            'release_note' => $note,
        ]);

        if ($updated !== 1) {
            throw new BlockException('Este bloqueio já foi encerrado.');
        }

        $block->refresh();

        foreach ($block->holds()->oldest('wallet_holds.id')->get() as $hold) {
            $this->holdService->releaseHold($hold);
        }

        $this->log('[INFO] bloqueio encerrado', $block);

        return $block->heldCents();
    }

    /**
     * Separa o que entrou desde a última vez, do bloqueio mais antigo para o mais novo, até completar cada um.
     *
     * @throws WalletException
     */
    public function captureMissing(Wallet $wallet): void
    {
        if ($this->incomplete($wallet)->doesntExist()) {
            return;
        }

        DB::transaction(function () use ($wallet): void {
            $this->lock($wallet->id);

            foreach ($this->incomplete($wallet)->oldest('id')->get() as $block) {
                $this->hold($block);
            }
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @return Builder<AccountBlock>
     */
    private function incomplete(Wallet $wallet): Builder
    {
        return AccountBlock::query()->where('wallet_id', $wallet->id)->where('status', BlockStatus::Active)->where('pending_cents', '>', 0);
    }

    /**
     * As contas da carteira já estão travadas: o saldo lido aqui não muda até o fim da transação.
     *
     * @throws WalletException
     */
    private function hold(AccountBlock $block): void
    {
        $cents = min($block->pending_cents, $this->balanceService->getAvailableBalance($block->wallet));

        if ($cents <= 0) {
            return;
        }

        $hold = $this->holdService->createHold($block->wallet, $cents, BlockType::Amount->label(), "block:{$block->id}:{$block->holds()->count()}");
        $block->holds()->attach($hold->id);
        $block->decrement('pending_cents', $cents);
        $this->log('[INFO] valor separado por bloqueio', $block, ['cents' => $cents, 'ledger_transaction_id' => $hold->ledger_transaction_id]);
    }

    /**
     * Quem faz mais de um lançamento na mesma transação trava antes todas as contas de cliente que vai tocar.
     */
    private function lock(int $walletId): void
    {
        $this->ledger->lockAccounts(LedgerAccount::query()
            ->where('wallet_id', $walletId)
            ->whereIn('kind', [AccountKind::Customer, AccountKind::Held])
            ->oldest('id')
            ->pluck('id'));
    }

    /**
     * @param  array<string, int|null>  $context
     */
    private function log(string $message, AccountBlock $block, array $context = []): void
    {
        DB::afterCommit(fn () => Log::channel('operator')->info($message, ['account_block_id' => $block->id, 'wallet_id' => $block->wallet_id, 'type' => $block->type->value, ...$context]));
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Blocks;

use App\Domain\Blocks\BlockStatus;
use App\Domain\Blocks\BlockType;
use App\Exceptions\Blocks\AccountBlockedException;
use App\Models\AccountBlock;
use Illuminate\Support\Facades\Log;

final class BlockGuard
{
    /**
     * Quem chama já travou a conta customer da carteira: é essa trava que põe o débito e o bloqueio em fila. A leitura é
     * travada porque uma foto antiga da transação esconderia o bloqueio gravado enquanto ela esperava.
     *
     * @throws AccountBlockedException
     */
    public function assertAllows(int $walletId, string $kind): void
    {
        if (in_array($kind, config('blocks.always_kinds'), true)) {
            return;
        }

        $isDebt = in_array($kind, config('blocks.debt_kinds'), true);

        $refusing = AccountBlock::query()
            ->where('wallet_id', $walletId)
            ->where('status', BlockStatus::Active)
            ->sharedLock()
            ->get()
            ->first(fn (AccountBlock $block): bool => match ($block->type) {
                BlockType::Total => true,
                BlockType::Outbound => ! $isDebt,
                BlockType::Amount => $block->pending_cents > 0,
            });

        if (is_null($refusing)) {
            return;
        }

        Log::channel('banking')->warning('[WARN] lançamento recusado por bloqueio da conta', ['wallet_id' => $walletId, 'kind' => $kind, 'account_block_id' => $refusing->id]);

        throw new AccountBlockedException;
    }
}

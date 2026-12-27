<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Access\UserRole;
use App\Domain\Blocks\BlockType;
use App\Models\AccountBlock;
use App\Models\User;
use App\Services\Bank\RecentConfirmation;
use App\Services\Blocks\AccountBlockService;
use RuntimeException;

/**
 * Pede WithHolders na mesma classe.
 */
trait WithOperators
{
    protected const string NOTE = 'Titular pediu conferência do cadastro';

    protected function operator(string $name = 'Olga Operadora'): User
    {
        $operator = User::factory()->create(['name' => $name]);
        $operator->forceFill(['role' => UserRole::Operator])->save();

        return $operator;
    }

    protected function block(User $holder, BlockType $type, ?int $cents = null, ?User $operator = null, string $reason = 'security_check'): AccountBlock
    {
        return app(AccountBlockService::class)->block($this->walletOf($holder), $type, $reason, self::NOTE, $cents, $operator ?? $this->operator(), $this->justConfirmed());
    }

    protected function releaseBlock(AccountBlock $block, ?User $operator = null): void
    {
        app(AccountBlockService::class)->release($block, 'Cadastro conferido com o titular', $operator ?? $this->operator(), $this->justConfirmed());
    }

    protected function justConfirmed(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('Confirmação vencida.');
    }
}

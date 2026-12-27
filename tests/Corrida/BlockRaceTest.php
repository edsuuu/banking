<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Domain\Blocks\BlockType;
use App\Models\LedgerEntry;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithHolders;
use Tests\Concerns\WithOperators;
use Tests\Corrida\Scenarios\Blocks\TransferUntilBlocked;

final class BlockRaceTest extends RaceTestCase
{
    use WithBankInvariants;
    use WithHolders;
    use WithOperators;

    private const int TRANSFERRING = 20;

    #[DataProvider('blocks')]
    public function test_no_transfer_passes_after_the_block_is_written(BlockType $type, ?int $cents): void
    {
        $marina = $this->holderWithAccount('Marina Costa', 5_000_000);
        $bruno = $this->holderWithAccount('Bruno Dias');
        $walletId = $this->walletOf($marina)->id;

        $results = $this->race(TransferUntilBlocked::class, self::TRANSFERRING + 1, [
            'wallet' => $walletId,
            'to' => $this->walletOf($bruno)->id,
            'operator' => $this->operator()->id,
            'type' => $type->value,
            'cents' => $cents,
        ]);

        $sent = array_sum(array_column($results, 'done'));
        $this->assertEquals(['bloqueou' => 1, 'recusada' => self::TRANSFERRING], $this->outcomes($results));
        $this->assertGreaterThan(0, $sent);
        $this->assertSame($sent, $this->cents($bruno));
        $this->assertSame(5_000_000 - $sent, $this->cents($marina) + $this->cents($marina, 'held'));
        $this->assertSame($results[0]['last_entry'], $this->lastEntry($marina));
        $this->assertBankInvariants();
    }

    /**
     * @return array<string, array{BlockType, int|null}>
     */
    public static function blocks(): array
    {
        return ['total' => [BlockType::Total, null], 'valor acima do saldo' => [BlockType::Amount, 9_000_000]];
    }

    private function lastEntry(User $holder): int
    {
        return (int) LedgerEntry::query()->whereRelation('account', 'code', "customer:{$this->walletOf($holder)->id}")->max('id');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Ledger;

use App\Domain\Ledger\Posting;
use App\Domain\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PostingTest extends TestCase
{
    public function test_debits_are_negative_and_credits_positive(): void
    {
        $posting = (new Posting)
            ->debit('customer:1', 10000, 'Transferência para Ana')
            ->credit('customer:2', 9000, 'Transferência de João')
            ->credit('admin_fee_income', 1000, 'Taxa');

        $posting->assertBalanced();

        $this->assertSame([
            'customer:1' => ['amount_cents' => -10000, 'memo' => 'Transferência para Ana'],
            'customer:2' => ['amount_cents' => 9000, 'memo' => 'Transferência de João'],
            'admin_fee_income' => ['amount_cents' => 1000, 'memo' => 'Taxa'],
        ], $posting->legs());
    }

    #[DataProvider('unbalancedPostings')]
    public function test_refuses_a_posting_that_does_not_close(Posting $posting): void
    {
        $this->expectException(InvalidArgumentException::class);

        $posting->assertBalanced();
    }

    /**
     * @return array<string, array{Posting}>
     */
    public static function unbalancedPostings(): array
    {
        return [
            'vazio' => [new Posting],
            'uma perna' => [(new Posting)->credit('customer:1', 100, 'Depósito')],
            'sobra um centavo' => [(new Posting)->debit('customer:1', 100, 'Saída')->credit('customer:2', 99, 'Entrada')],
        ];
    }

    #[DataProvider('impossibleAmounts')]
    public function test_refuses_an_impossible_leg(int $cents): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Posting)->debit('customer:1', $cents, 'Saída');
    }

    /**
     * @return array<string, array{int}>
     */
    public static function impossibleAmounts(): array
    {
        return ['zero' => [0], 'negativo' => [-1], 'acima do teto' => [Money::MAX_CENTS + 1]];
    }

    public function test_refuses_the_same_account_twice(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Posting)->debit('customer:1', 100, 'Saída')->credit('customer:1', 100, 'Entrada');
    }
}

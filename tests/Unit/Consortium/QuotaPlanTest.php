<?php

declare(strict_types=1);

namespace Tests\Unit\Consortium;

use App\Domain\Consortium\QuotaPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class QuotaPlanTest extends TestCase
{
    /**
     * Exemplo conferido fora do sistema: crédito de R$ 60.000,00, taxa de 15% e reserva de 3%.
     */
    public function test_the_whole_term_has_equal_installments(): void
    {
        $plan = QuotaPlan::installments(6000000, 150000, 30000, 24);

        $this->assertSame(array_fill(0, 24, ['fund_cents' => 250000, 'reserve_cents' => 7500, 'fee_cents' => 37500]), $plan);
    }

    public function test_who_joins_later_pays_the_same_total_and_the_last_takes_the_leftover(): void
    {
        $plan = QuotaPlan::installments(6000000, 150000, 30000, 23);

        $this->assertCount(23, $plan);
        $this->assertSame(array_fill(0, 22, ['fund_cents' => 260869, 'reserve_cents' => 7826, 'fee_cents' => 39130]), array_slice($plan, 0, 22));
        $this->assertSame(['fund_cents' => 260882, 'reserve_cents' => 7828, 'fee_cents' => 39140], $plan[22]);
        $this->assertSame(7080000, array_sum(array_map(array_sum(...), $plan)));
    }

    public function test_every_term_adds_up_to_one_letter_and_the_rates(): void
    {
        foreach ([1234567, 6000000, 9999999] as $credit) {
            foreach (range(1, 120) as $count) {
                $plan = QuotaPlan::installments($credit, 150000, 30000, $count);

                $this->assertCount($count, $plan);
                $this->assertSame($credit, array_sum(array_column($plan, 'fund_cents')));
                $this->assertSame(intdiv($credit * 3 + 50, 100), array_sum(array_column($plan, 'reserve_cents')));
                $this->assertSame(intdiv($credit * 15 + 50, 100), array_sum(array_column($plan, 'fee_cents')));
            }
        }
    }

    #[TestWith([6000000, 150000, 30000, 0])]
    #[TestWith([0, 150000, 30000, 12])]
    #[TestWith([6000000, -1, 30000, 12])]
    #[TestWith([6000000, 150000, -1, 12])]
    public function test_a_plan_that_makes_no_sense_is_refused(int $credit, int $fee, int $reserve, int $count): void
    {
        $this->expectException(InvalidArgumentException::class);

        QuotaPlan::installments($credit, $fee, $reserve, $count);
    }

    public function test_the_payment_is_split_and_a_group_without_reserve_has_no_reserve_leg(): void
    {
        $posting = QuotaPlan::payment('customer:7', 3, ['fund_cents' => 250000, 'reserve_cents' => 7500, 'fee_cents' => 37500], 'Parcela');
        $posting->assertBalanced();

        $this->assertSame(
            ['customer:7' => -295000, 'consortium_fund:3' => 250000, 'consortium_reserve:3' => 7500, 'admin_fee_income' => 37500],
            array_map(fn (array $leg): int => $leg['amount_cents'], $posting->legs()),
        );
        $this->assertArrayNotHasKey('consortium_reserve:3', QuotaPlan::payment('customer:7', 3, ['fund_cents' => 100, 'reserve_cents' => 0, 'fee_cents' => 1], 'Parcela')->legs());
    }
}

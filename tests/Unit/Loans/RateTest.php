<?php

declare(strict_types=1);

namespace Tests\Unit\Loans;

use App\Domain\Loans\LateCharges;
use App\Domain\Loans\Rate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RateTest extends TestCase
{
    public function test_half_a_cent_goes_up(): void
    {
        $this->assertSame([0, 1, 1, 2], [Rate::divide(49, 100), Rate::divide(50, 100), Rate::divide(149, 100), Rate::divide(150, 100)]);
    }

    public function test_the_yearly_rate_compounds_the_monthly_one(): void
    {
        $this->assertSame([409200, 126800, 0], [Rate::annual(29000), Rate::annual(10000), Rate::annual(0)]);
    }

    public function test_a_rate_is_written_with_two_places(): void
    {
        $this->assertSame(['46,91%', '2,90%', '0,00%', '100,00%'], [Rate::percent(469100), Rate::percent(29000), Rate::percent(0), Rate::percent(1_000_000)]);
    }

    public function test_the_fine_is_two_percent_of_the_installment(): void
    {
        $this->assertSame(1997, LateCharges::fee(99863, 20000));
    }

    #[DataProvider('lateDays')]
    public function test_the_late_interest_is_simple_over_a_month_of_thirty_days(int $days, int $cents): void
    {
        $this->assertSame($cents, LateCharges::interest(99863, $days, 10000));
    }

    /**
     * @return list<array{int, int}>
     */
    public static function lateDays(): array
    {
        return [[0, 0], [1, 33], [3, 100], [10, 333], [30, 999], [60, 1997]];
    }
}

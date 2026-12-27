<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Cards;

use App\Domain\Cards\InstallmentPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InstallmentPlanTest extends TestCase
{
    /**
     * @param  array<int, int>  $expected
     */
    #[DataProvider('splits')]
    public function test_the_cent_left_over_goes_to_the_last_installment(int $cents, int $installments, array $expected): void
    {
        $this->assertSame($expected, (new InstallmentPlan($cents, $installments))->installments);
        $this->assertSame($cents, array_sum($expected));
    }

    /**
     * @return array<string, array{int, int, array<int, int>}>
     */
    public static function splits(): array
    {
        return [
            'exata' => [30000, 3, [1 => 10000, 2 => 10000, 3 => 10000]],
            'sobra um centavo' => [10000, 3, [1 => 3333, 2 => 3333, 3 => 3334]],
            'à vista' => [999, 1, [1 => 999]],
            'um centavo cada' => [2, 2, [1 => 1, 2 => 1]],
        ];
    }

    public function test_an_installment_without_a_cent_does_not_exist(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new InstallmentPlan(11, 12);
    }

    /**
     * @param  array<int, int>  $expected
     */
    #[DataProvider('refunds')]
    public function test_the_refund_takes_from_the_last_installment_to_the_first(int $returned, int $cents, array $expected): void
    {
        $this->assertSame($expected, (new InstallmentPlan(30000, 3))->refund($returned, $cents));
    }

    /**
     * @return array<string, array{int, int, array<int, int>}>
     */
    public static function refunds(): array
    {
        return [
            'total' => [0, 30000, [3 => 10000, 2 => 10000, 1 => 10000]],
            'uma e meia' => [0, 15000, [3 => 10000, 2 => 5000]],
            'segue de onde o anterior parou' => [15000, 15000, [2 => 5000, 1 => 10000]],
            'dentro de uma parcela' => [2000, 3000, [3 => 3000]],
            'até a borda' => [10000, 10000, [2 => 10000]],
        ];
    }

    public function test_refunds_one_by_one_give_back_each_installment_exactly(): void
    {
        $plan = new InstallmentPlan(10001, 12);
        $given = [];

        for ($returned = 0; $returned < 10001; $returned += $cents) {
            $cents = min(777, 10001 - $returned);

            foreach ($plan->refund($returned, $cents) as $number => $part) {
                $given[$number] = ($given[$number] ?? 0) + $part;
            }
        }

        ksort($given);
        $this->assertSame($plan->installments, $given);
    }
}

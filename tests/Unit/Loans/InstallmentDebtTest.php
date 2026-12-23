<?php

declare(strict_types=1);

namespace Tests\Unit\Loans;

use App\Domain\Loans\InstallmentDebt;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class InstallmentDebtTest extends TestCase
{
    /**
     * Encargos, juros e amortização, nesta ordem (Código Civil, art. 354, e regra do contrato para os encargos).
     */
    public function test_a_payment_abates_charges_then_interest_then_amortization(): void
    {
        $debt = $this->debt();

        $this->assertSame(110000, $debt->remainingOn($this->day('2027-03-01')));

        $this->assertSame(0, $debt->pay(4000, $this->day('2027-03-01')));
        $this->assertSame([4000, 0, 0], $this->paid($debt));

        $this->assertSame(0, $debt->pay(16000, $this->day('2027-03-01')));
        $this->assertSame([10000, 10000, 0], $this->paid($debt));

        $this->assertSame(0, $debt->pay(15000, $this->day('2027-03-01')));
        $this->assertSame([10000, 20000, 5000], $this->paid($debt));
        $this->assertSame(75000, $debt->remainingOn($this->day('2027-03-01')));
    }

    public function test_what_is_left_over_comes_back(): void
    {
        $debt = $this->debt();

        $this->assertSame(500, $debt->pay(110500, $this->day('2027-03-01')));
        $this->assertSame(0, $debt->remainingOn($this->day('2027-12-01')));
    }

    /**
     * O exemplo da quebra: 150 no dia 0, 150 no dia 30, quebra no dia 60. A mora já apurada fica guardada quando a
     * base diminui; recalcular tudo sobre a base nova apagaria mora vencida, e sobre a antiga cobraria a mais.
     */
    public function test_the_late_interest_follows_the_smaller_base_from_the_day_of_each_payment(): void
    {
        $debt = $this->debt();
        $debt->pay(15000, $this->day('2027-03-01'));

        $this->assertSame(950, $debt->remainingOn($this->day('2027-03-31')) - 95000);

        $debt->pay(15000, $this->day('2027-03-31'));

        $this->assertSame([10950, 19050, 0], $this->paid($debt));
        $this->assertSame(81760, $debt->remainingOn($this->day('2027-04-30')));
    }

    public function test_a_payment_that_only_covers_charges_does_not_restart_the_count(): void
    {
        $debt = $this->debt();

        foreach (range(1, 10) as $day) {
            $debt->pay(10, $this->day('2027-03-01')->modify("+{$day} days"));
        }

        $this->assertSame(110000 + 333 - 100, $debt->remainingOn($this->day('2027-03-11')));
    }

    public function test_an_installment_that_is_not_late_has_no_charges(): void
    {
        $debt = new InstallmentDebt(80000, 20000, 10000);

        $this->assertSame([0, 100000], [$debt->chargesOn($this->day('2030-01-01')), $debt->remainingOn($this->day('2030-01-01'))]);
    }

    private function debt(): InstallmentDebt
    {
        return new InstallmentDebt(80000, 20000, 10000, lateFeeCents: 10000, lateSince: $this->day('2027-03-01'));
    }

    /**
     * @return array{int, int, int}
     */
    private function paid(InstallmentDebt $debt): array
    {
        return [$debt->paidChargesCents, $debt->paidInterestCents, $debt->paidAmortizationCents];
    }

    private function day(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date);
    }
}

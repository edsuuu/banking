<?php

declare(strict_types=1);

namespace Tests\Unit\Debts;

use App\Domain\Debts\AgreementQuote;
use App\Domain\Debts\PaymentImputation;
use App\Domain\Loans\InstallmentDebt;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class PaymentImputationTest extends TestCase
{
    private CarbonImmutable $start;

    protected function setUp(): void
    {
        $this->start = CarbonImmutable::parse('2027-03-01');
    }

    public function test_the_example_of_the_architecture_leaves_817_60(): void
    {
        $debt = $this->debt(80000, 20000, 10000);

        $this->assertSame(0, PaymentImputation::apply([$debt], [$this->payment(0, 15000), $this->payment(30, 15000)]));
        $this->assertSame([10950, 19050, 0], [$debt->paidChargesCents, $debt->paidInterestCents, $debt->paidAmortizationCents]);
        $this->assertSame(81760, $debt->remainingOn($this->start->addDays(60)));
    }

    public function test_the_oldest_installment_is_closed_before_the_next_one_gets_anything(): void
    {
        $debts = [$this->debt(10000, 2000, 500), $this->debt(10000, 1000, 300)];

        PaymentImputation::apply($debts, [$this->payment(0, 13000)]);

        $this->assertSame([500, 2000, 10000], [$debts[0]->paidChargesCents, $debts[0]->paidInterestCents, $debts[0]->paidAmortizationCents]);
        $this->assertSame([300, 200, 0], [$debts[1]->paidChargesCents, $debts[1]->paidInterestCents, $debts[1]->paidAmortizationCents]);
        $this->assertSame(0, $debts[0]->remainingOn($this->start->addDays(60)));
    }

    public function test_what_does_not_fit_in_the_debt_is_returned(): void
    {
        $this->assertSame(100, PaymentImputation::apply([$this->debt(1000, 200, 50)], [$this->payment(0, 1350)]));
    }

    /**
     * Quem pagou tudo menos a última parcela, no pior caso, ainda deve: com 1% ao mês e até 12 parcelas os juros do
     * acordo cabem no principal que faltou.
     */
    public function test_a_broken_agreement_never_took_more_than_the_debt(): void
    {
        foreach ([2001, 9999, 61595, 105000, 2000000] as $base) {
            for ($installments = 2; $installments <= 12; $installments++) {
                $quote = new AgreementQuote($base - 1000, 1000, 500, 500, intdiv($base, 10), $installments, 10000, $this->start);
                $debt = $this->debt($base - 1000, 1000, 500);
                $payments = [$this->payment(0, intdiv($base, 10))];

                foreach (array_slice($quote->installments, 0, -1) as $row) {
                    $payments[] = ['date' => $row['due_date'], 'cents' => $row['principal_cents'] + $row['interest_cents']];
                }

                $this->assertSame(0, PaymentImputation::apply([$debt], $payments), "{$base} em {$installments}");
            }
        }
    }

    private function debt(int $amortization, int $interest, int $charges): InstallmentDebt
    {
        return new InstallmentDebt($amortization, $interest, 10000, $charges, 0, $this->start);
    }

    /**
     * @return array{date: CarbonImmutable, cents: int}
     */
    private function payment(int $day, int $cents): array
    {
        return ['date' => $this->start->addDays($day), 'cents' => $cents];
    }
}

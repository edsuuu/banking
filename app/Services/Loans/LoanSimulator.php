<?php

declare(strict_types=1);

namespace App\Services\Loans;

use App\Domain\Loans\AmortizationSchedule;
use App\Domain\Loans\AmortizationSystem;
use App\Domain\Loans\EffectiveCost;
use App\Domain\Loans\IofCalculator;
use App\Domain\Loans\LoanQuote;
use App\Domain\Money;
use App\Exceptions\Loans\LoanException;
use App\Services\Bank\BusinessDate;

final readonly class LoanSimulator
{
    public function __construct(private BusinessDate $businessDate) {}

    /**
     * Não lê nem grava nada além da data contábil. As parcelas vencem no mesmo dia dos meses seguintes ou, em mês
     * mais curto, no último dia dele.
     *
     * @throws LoanException
     */
    public function simulate(AmortizationSystem $system, int $principalCents, int $installments): LoanQuote
    {
        $this->assertOffered($principalCents, $installments);

        $rate = (int) config('loans.monthly_rate_ppm');
        $today = $this->businessDate->today();
        [$rows, $amortizations, $payments] = [[], [], []];

        foreach (AmortizationSchedule::build($system, $principalCents, $rate, $installments) as $row) {
            $dueDate = $today->addMonthsNoOverflow($row['number']);
            $days = (int) $today->diffInDays($dueDate);

            $rows[] = [...$row, 'due_date' => $dueDate];
            $amortizations[] = ['days' => $days, 'cents' => $row['amortization_cents']];
            $payments[] = ['days' => $days, 'cents' => $row['amortization_cents'] + $row['interest_cents']];
        }

        $iof = IofCalculator::calculate($amortizations, (int) config('loans.iof.daily_ppm'), (int) config('loans.iof.additional_ppm'), (int) config('loans.iof.maximum_days'));

        return new LoanQuote(
            $system,
            $principalCents,
            $rate,
            $iof['daily_cents'],
            $iof['additional_cents'],
            EffectiveCost::annualPpm($principalCents - $iof['daily_cents'] - $iof['additional_cents'], $payments),
            $rows,
        );
    }

    /**
     * @throws LoanException
     */
    private function assertOffered(int $principalCents, int $installments): void
    {
        [$minimum, $limit] = [(int) config('loans.minimum_cents'), (int) config('loans.limit_cents')];

        if ($principalCents < $minimum || $principalCents > $limit) {
            throw new LoanException('O empréstimo vai de '.Money::label($minimum).' a '.Money::label($limit).'.');
        }

        [$fewest, $most] = [(int) config('loans.minimum_installments'), (int) config('loans.maximum_installments')];

        if ($installments < $fewest || $installments > $most) {
            throw new LoanException("O número de parcelas vai de {$fewest} a {$most}.");
        }
    }
}

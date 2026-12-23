<?php

declare(strict_types=1);

namespace App\Domain\Loans;

use DateTimeImmutable;

final readonly class LoanQuote
{
    /**
     * @param  non-empty-list<array{number: int, amortization_cents: int, interest_cents: int, balance_cents: int, due_date: DateTimeImmutable}>  $installments
     */
    public function __construct(
        public AmortizationSystem $system,
        public int $principalCents,
        public int $monthlyRatePpm,
        public int $iofDailyCents,
        public int $iofAdditionalCents,
        public int $effectiveCostPpm,
        public array $installments,
    ) {}

    public function iofCents(): int
    {
        return $this->iofDailyCents + $this->iofAdditionalCents;
    }

    public function netCents(): int
    {
        return $this->principalCents - $this->iofCents();
    }

    public function interestCents(): int
    {
        return array_sum(array_column($this->installments, 'interest_cents'));
    }

    public function totalCents(): int
    {
        return $this->principalCents + $this->interestCents();
    }
}

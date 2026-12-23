<?php

declare(strict_types=1);

namespace App\Domain\Debts;

use App\Domain\Loans\AmortizationSchedule;
use App\Domain\Loans\AmortizationSystem;
use App\Domain\Loans\EffectiveCost;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A conta de um acordo: o que se devia, menos o desconto, é o total. Com zero parcelas o acordo é à vista e a entrada
 * é o total. Nas parcelas o principal é igual e os juros caem, como na SAC.
 */
final readonly class AgreementQuote
{
    /** @var list<array{number: int, due_date: CarbonImmutable, principal_cents: int, interest_cents: int}> */
    public array $installments;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        public int $amortizationCents,
        public int $interestCents,
        public int $chargesCents,
        public int $discountCents,
        public int $downPaymentCents,
        int $installments,
        public int $monthlyRatePpm,
        private CarbonImmutable $date,
    ) {
        if ($discountCents < 0 || $discountCents > $chargesCents) {
            throw new InvalidArgumentException('O desconto vai de zero até o valor dos encargos.');
        }

        $financed = $this->totalCents() - $downPaymentCents;

        if ($downPaymentCents < 1 || $financed < $installments || ($installments === 0 && $financed !== 0)) {
            throw new InvalidArgumentException('A entrada não combina com o total e o número de parcelas.');
        }

        $rows = [];

        foreach ($installments === 0 ? [] : AmortizationSchedule::build(AmortizationSystem::Sac, $financed, $monthlyRatePpm, $installments) as $row) {
            $rows[] = [
                'number' => $row['number'],
                'due_date' => $date->addMonthsNoOverflow($row['number']),
                'principal_cents' => $row['amortization_cents'],
                'interest_cents' => $row['interest_cents'],
            ];
        }

        $this->installments = $rows;
    }

    public function originalCents(): int
    {
        return $this->amortizationCents + $this->interestCents + $this->chargesCents;
    }

    public function totalCents(): int
    {
        return $this->originalCents() - $this->discountCents;
    }

    public function agreementInterestCents(): int
    {
        return array_sum(array_column($this->installments, 'interest_cents'));
    }

    /**
     * Nulo à vista, que não financia nada.
     */
    public function effectiveCostPpm(): ?int
    {
        if ($this->installments === []) {
            return null;
        }

        return EffectiveCost::annualPpm($this->totalCents() - $this->downPaymentCents, array_map(fn (array $row): array => [
            'days' => (int) $this->date->diffInDays($row['due_date']),
            'cents' => $row['principal_cents'] + $row['interest_cents'],
        ], $this->installments));
    }
}

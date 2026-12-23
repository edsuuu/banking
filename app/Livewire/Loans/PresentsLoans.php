<?php

declare(strict_types=1);

namespace App\Livewire\Loans;

use App\Domain\Loans\LoanQuote;
use App\Domain\Loans\Rate;
use App\Domain\Money;

trait PresentsLoans
{
    /**
     * @return array<string, mixed>
     */
    private function presentQuote(LoanQuote $quote): array
    {
        $rows = array_map(fn (array $row): array => [
            'number' => $row['number'],
            'dueDate' => $row['due_date']->format('d/m/Y'),
            'amortization' => Money::digits($row['amortization_cents']),
            'interest' => Money::digits($row['interest_cents']),
            'total' => Money::digits($row['amortization_cents'] + $row['interest_cents']),
            'balance' => Money::digits($row['balance_cents']),
        ], $quote->installments);

        return [
            'system' => $quote->system->value,
            'label' => $quote->system->label(),
            'count' => count($rows),
            'principal' => Money::label($quote->principalCents),
            'net' => Money::label($quote->netCents()),
            'iof' => Money::label($quote->iofCents()),
            'interest' => Money::label($quote->interestCents()),
            'total' => Money::label($quote->totalCents()),
            'monthlyRate' => Rate::percent($quote->monthlyRatePpm),
            'annualRate' => Rate::percent(Rate::annual($quote->monthlyRatePpm)),
            'effectiveCost' => Rate::percent($quote->effectiveCostPpm),
            'rows' => $rows,
            'first' => $rows[0],
            'last' => $rows[count($rows) - 1],
        ];
    }
}

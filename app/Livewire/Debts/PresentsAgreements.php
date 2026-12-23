<?php

declare(strict_types=1);

namespace App\Livewire\Debts;

use App\Domain\Debts\AgreementQuote;
use App\Domain\Debts\AgreementStatus;
use App\Domain\Loans\Rate;
use App\Domain\Money;
use App\Models\DebtAgreement;
use App\Models\DebtAgreementInstallment;
use Carbon\CarbonImmutable;

trait PresentsAgreements
{
    /**
     * @return array<string, mixed>
     */
    private function presentQuote(AgreementQuote $quote): array
    {
        $rows = $quote->installments;
        $amounts = array_map(fn (array $row): string => Money::label($row['principal_cents'] + $row['interest_cents']), $rows);
        $effectiveCost = $quote->effectiveCostPpm();

        return [
            'amortization' => Money::label($quote->amortizationCents),
            'interest' => Money::label($quote->interestCents),
            'charges' => Money::label($quote->chargesCents),
            'original' => Money::label($quote->originalCents()),
            'discount' => Money::label($quote->discountCents),
            'total' => Money::label($quote->totalCents()),
            'downPayment' => Money::label($quote->downPaymentCents),
            'agreementInterest' => Money::label($quote->agreementInterestCents()),
            'everything' => Money::label($quote->totalCents() + $quote->agreementInterestCents()),
            'monthlyRate' => Rate::percent($quote->monthlyRatePpm),
            'annualRate' => Rate::percent(Rate::annual($quote->monthlyRatePpm)),
            'effectiveCost' => is_null($effectiveCost) ? null : Rate::percent($effectiveCost),
            'count' => count($rows),
            'firstAmount' => $amounts[0] ?? null,
            'firstDate' => ($rows[0]['due_date'] ?? null)?->format('d/m/Y'),
            'lastAmount' => $amounts[count($rows) - 1] ?? null,
            'lastDate' => ($rows[count($rows) - 1]['due_date'] ?? null)?->format('d/m/Y'),
        ];
    }

    /**
     * @return array{status: string, tone: string}
     */
    private function presentStatus(DebtAgreement $agreement, CarbonImmutable $today): array
    {
        $isLate = $agreement->status === AgreementStatus::Active
            && $agreement->installments->contains(fn (DebtAgreementInstallment $installment): bool => is_null($installment->paid_on) && $installment->due_date->lessThan($today));

        return [
            'status' => $isLate ? 'Parcela vencida' : $agreement->status->label(),
            'tone' => match (true) {
                $isLate => 'warn',
                $agreement->status === AgreementStatus::Fulfilled => 'ok',
                $agreement->status === AgreementStatus::Broken => 'error',
                default => 'info',
            },
        ];
    }
}

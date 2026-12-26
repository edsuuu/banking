<?php

declare(strict_types=1);

namespace App\Services\Debts;

use App\Domain\Debts\AgreementQuote;
use App\Domain\Loans\InstallmentStatus;
use App\Domain\Loans\Rate;
use App\Domain\Money;
use App\Exceptions\Debts\DebtException;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Services\Bank\BusinessDate;
use Illuminate\Database\Eloquent\Collection;

/**
 * Propostas para tudo o que está em atraso num contrato hoje. Só lê.
 */
final readonly class AgreementSimulator
{
    public function __construct(private BusinessDate $businessDate) {}

    /**
     * @throws DebtException
     */
    public function cash(Loan $loan): AgreementQuote
    {
        $debt = $this->debtOf($loan);
        $discount = Rate::of($debt['charges'], (int) config('debts.cash_discount_ppm'));

        return $this->quote($debt, $discount, array_sum($debt) - $discount, 0);
    }

    /**
     * @throws DebtException
     */
    public function inInstallments(Loan $loan, int $downPaymentCents, int $installments): AgreementQuote
    {
        [$fewest, $most] = [(int) config('debts.minimum_installments'), (int) config('debts.maximum_installments')];

        if ($installments < $fewest || $installments > $most) {
            throw new DebtException("O número de parcelas vai de {$fewest} a {$most}.");
        }

        $debt = $this->debtOf($loan);
        $discount = $this->installmentDiscount($debt);
        $minimum = $this->minimumDownPayment($loan);
        $maximum = array_sum($debt) - $discount - $installments;

        if ($maximum < $minimum) {
            throw new DebtException('Esta dívida é pequena demais para tantas parcelas. Escolha menos parcelas ou o acordo à vista.');
        }

        if ($downPaymentCents < $minimum || $downPaymentCents > $maximum) {
            throw new DebtException('A entrada vai de '.Money::label($minimum).' a '.Money::label($maximum).'.');
        }

        return $this->quote($debt, $discount, $downPaymentCents, $installments);
    }

    /**
     * @throws DebtException
     */
    public function minimumDownPayment(Loan $loan): int
    {
        $debt = $this->debtOf($loan);

        return max(1, Rate::of(array_sum($debt) - $this->installmentDiscount($debt), (int) config('debts.minimum_down_payment_ppm')));
    }

    /**
     * @return Collection<int, LoanInstallment>
     */
    public function overdueOf(Loan $loan): Collection
    {
        return $loan->installments()->with('loan')->where('status', InstallmentStatus::Overdue)->get();
    }

    /**
     * @return array{amortization: int, interest: int, charges: int}
     *
     * @throws DebtException
     */
    private function debtOf(Loan $loan): array
    {
        $debts = $this->overdueOf($loan)->map(fn (LoanInstallment $installment) => $installment->debt());

        if ($debts->isEmpty()) {
            throw new DebtException('Este contrato não tem parcela em atraso.');
        }

        $today = $this->businessDate->today();

        return [
            'amortization' => $debts->sum(fn ($debt): int => $debt->amortization()),
            'interest' => $debts->sum(fn ($debt): int => $debt->interest()),
            'charges' => $debts->sum(fn ($debt): int => $debt->chargesOn($today)),
        ];
    }

    /**
     * @param  array{amortization: int, interest: int, charges: int}  $debt
     */
    private function installmentDiscount(array $debt): int
    {
        return Rate::of($debt['charges'], (int) config('debts.installment_discount_ppm'));
    }

    /**
     * @param  array{amortization: int, interest: int, charges: int}  $debt
     */
    private function quote(array $debt, int $discountCents, int $downPaymentCents, int $installments): AgreementQuote
    {
        return new AgreementQuote(
            $debt['amortization'],
            $debt['interest'],
            $debt['charges'],
            $discountCents,
            $downPaymentCents,
            $installments,
            $installments === 0 ? 0 : (int) config('debts.monthly_rate_ppm'),
            $this->businessDate->today(),
        );
    }
}

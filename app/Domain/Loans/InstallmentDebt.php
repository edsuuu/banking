<?php

declare(strict_types=1);

namespace App\Domain\Loans;

use DateTimeImmutable;

/**
 * O que falta de uma parcela num dia. A mora é a já apurada mais a que corre desde $lateSince sobre a amortização e
 * os juros não pagos; quando essa base diminui, a mora até ali é guardada e a contagem recomeça sobre a menor.
 */
final class InstallmentDebt
{
    public function __construct(
        private readonly int $amortizationCents,
        private readonly int $interestCents,
        private readonly int $lateInterestMonthlyPpm,
        private readonly int $lateFeeCents = 0,
        public private(set) int $lateInterestCents = 0,
        public private(set) ?DateTimeImmutable $lateSince = null,
        public private(set) int $paidAmortizationCents = 0,
        public private(set) int $paidInterestCents = 0,
        public private(set) int $paidChargesCents = 0,
    ) {}

    public function amortization(): int
    {
        return $this->amortizationCents - $this->paidAmortizationCents;
    }

    public function interest(): int
    {
        return $this->interestCents - $this->paidInterestCents;
    }

    public function chargesOn(DateTimeImmutable $date): int
    {
        return is_null($this->lateSince) ? 0 : $this->lateFeeCents + $this->lateInterestOn($date) - $this->paidChargesCents;
    }

    public function lateInterestOn(DateTimeImmutable $date): int
    {
        if (is_null($this->lateSince) || $date <= $this->lateSince) {
            return $this->lateInterestCents;
        }

        return $this->lateInterestCents + LateCharges::interest($this->base(), (int) $this->lateSince->diff($date)->days, $this->lateInterestMonthlyPpm);
    }

    public function remainingOn(DateTimeImmutable $date): int
    {
        return $this->base() + $this->chargesOn($date);
    }

    /**
     * Abate encargos, depois juros, depois amortização, e devolve o que sobrou do pagamento.
     */
    public function pay(int $cents, DateTimeImmutable $date): int
    {
        $charges = min($cents, $this->chargesOn($date));
        $interest = min($cents - $charges, $this->interest());
        $amortization = min($cents - $charges - $interest, $this->amortization());

        if ($interest + $amortization > 0 && ! is_null($this->lateSince)) {
            $this->lateInterestCents = $this->lateInterestOn($date);
            $this->lateSince = max($date, $this->lateSince);
        }

        $this->paidChargesCents += $charges;
        $this->paidInterestCents += $interest;
        $this->paidAmortizationCents += $amortization;

        return $cents - $charges - $interest - $amortization;
    }

    private function base(): int
    {
        return $this->amortization() + $this->interest();
    }
}

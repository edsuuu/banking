<?php

declare(strict_types=1);

namespace App\Domain\Debts;

use App\Domain\Loans\InstallmentDebt;
use DateTimeImmutable;

final class PaymentImputation
{
    /**
     * Abate cada pagamento na data dele, da parcela mais antiga para a mais nova, e devolve o que não coube em nenhuma.
     *
     * @param  list<InstallmentDebt>  $debts  da mais antiga para a mais nova
     * @param  list<array{date: DateTimeImmutable, cents: int}>  $payments  em ordem de data
     */
    public static function apply(array $debts, array $payments): int
    {
        $leftover = 0;

        foreach ($payments as ['date' => $date, 'cents' => $cents]) {
            foreach ($debts as $debt) {
                $cents = $debt->pay($cents, $date);
            }

            $leftover += $cents;
        }

        return $leftover;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Loans;

final class LateCharges
{
    private const int DAYS_IN_MONTH = 30;

    public static function fee(int $installmentCents, int $feePpm): int
    {
        return Rate::of($installmentCents, $feePpm);
    }

    /**
     * Sempre o total desde o começo do atraso. Somar a mora arredondada de cada dia daria outro valor.
     */
    public static function interest(int $unpaidCents, int $days, int $monthlyPpm): int
    {
        return Rate::divide($unpaidCents * $days * $monthlyPpm, self::DAYS_IN_MONTH * Rate::ONE);
    }
}

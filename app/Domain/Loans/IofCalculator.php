<?php

declare(strict_types=1);

namespace App\Domain\Loans;

final class IofCalculator
{
    /**
     * Diário sobre a amortização de cada parcela, por dias corridos até o vencimento, mais o adicional uma vez sobre
     * o principal. O total é arredondado uma vez só: parcela a parcela, ele muda em centavos.
     *
     * @param  list<array{days: int, cents: int}>  $amortizations
     * @return array{daily_cents: int, additional_cents: int}
     */
    public static function calculate(array $amortizations, int $dailyPpm, int $additionalPpm, int $maximumDays): array
    {
        $daily = 0;

        foreach ($amortizations as ['days' => $days, 'cents' => $cents]) {
            $daily += $cents * min($days, $maximumDays) * $dailyPpm;
        }

        $additional = array_sum(array_column($amortizations, 'cents')) * $additionalPpm;
        $additionalCents = Rate::divide($additional, Rate::ONE);

        return ['daily_cents' => Rate::divide($daily + $additional, Rate::ONE) - $additionalCents, 'additional_cents' => $additionalCents];
    }
}

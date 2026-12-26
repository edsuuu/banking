<?php

declare(strict_types=1);

namespace App\Domain\Loans;

final class EffectiveCost
{
    private const int SCALE = 30;

    private const int STEPS = 80;

    private const int DAYS_IN_YEAR = 365;

    /**
     * Custo efetivo total: a taxa anual que iguala o valor recebido às parcelas, em dias corridos e ano de 365. Procura
     * por metades o desconto de um dia, porque com ele todo expoente é inteiro.
     *
     * @param  list<array{days: int, cents: int}>  $payments  em ordem de data
     */
    public static function annualPpm(int $receivedCents, array $payments): int
    {
        [$low, $high] = ['0', '1'];

        for ($step = 0; $step < self::STEPS; $step++) {
            $discount = bcdiv(bcadd($low, $high, self::SCALE), '2', self::SCALE);

            if (bccomp(self::presentValue($payments, $discount), (string) $receivedCents, self::SCALE) > 0) {
                $high = $discount;
            } else {
                $low = $discount;
            }
        }

        return Rate::fromGrowth(bcdiv('1', self::power($high, self::DAYS_IN_YEAR), self::SCALE));
    }

    /**
     * @param  list<array{days: int, cents: int}>  $payments
     * @param  numeric-string  $dailyDiscount
     * @return numeric-string
     */
    private static function presentValue(array $payments, string $dailyDiscount): string
    {
        $value = '0';

        for ($index = count($payments) - 1; $index >= 0; $index--) {
            $gap = $payments[$index]['days'] - ($payments[$index - 1]['days'] ?? 0);
            $value = bcmul(bcadd($value, (string) $payments[$index]['cents'], self::SCALE), self::power($dailyDiscount, $gap), self::SCALE);
        }

        return $value;
    }

    /**
     * O bcpow guarda todas as casas do resultado e fica lento com expoente grande.
     *
     * @param  numeric-string  $base
     * @return numeric-string
     */
    private static function power(string $base, int $exponent): string
    {
        $result = '1';

        while ($exponent > 0) {
            if ($exponent % 2 === 1) {
                $result = bcmul($result, $base, self::SCALE);
            }

            $base = bcmul($base, $base, self::SCALE);
            $exponent = intdiv($exponent, 2);
        }

        return $result;
    }
}

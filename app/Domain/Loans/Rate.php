<?php

declare(strict_types=1);

namespace App\Domain\Loans;

use App\Domain\Money;

/**
 * Taxa é inteiro em partes por milhão: 2,9% são 29.000. O arredondamento para o centavo mora só aqui.
 */
final class Rate
{
    public const int ONE = 1_000_000;

    private const int SCALE = 80;

    /**
     * Divide e arredonda para o inteiro mais perto; a metade sobe. Só para valores que não são negativos.
     */
    public static function divide(int $numerator, int $denominator): int
    {
        return intdiv(2 * $numerator + $denominator, 2 * $denominator);
    }

    public static function of(int $cents, int $ppm): int
    {
        return self::divide($cents * $ppm, self::ONE);
    }

    /**
     * Taxa anual equivalente, com duas casas na porcentagem.
     */
    public static function annual(int $monthlyPpm): int
    {
        return self::fromGrowth(bcpow(bcdiv((string) (self::ONE + $monthlyPpm), (string) self::ONE, 6), '12', self::SCALE));
    }

    /**
     * De quanto um real virou em um ano para a taxa em ppm: "1.4091" vira 409.100.
     *
     * @param  numeric-string  $growth
     */
    public static function fromGrowth(string $growth): int
    {
        return (int) bcround(bcmul(bcsub($growth, '1', self::SCALE), '10000', self::SCALE)) * 100;
    }

    public static function percent(int $ppm): string
    {
        return Money::digits(self::divide($ppm, 100)).'%';
    }
}

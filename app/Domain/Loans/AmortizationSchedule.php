<?php

declare(strict_types=1);

namespace App\Domain\Loans;

use InvalidArgumentException;

final class AmortizationSchedule
{
    private const int SCALE = 40;

    /**
     * Os juros de cada parcela são arredondados ao centavo. Na Price a parcela é igual e a última ajusta; na SAC a
     * amortização é igual e a última leva o que sobra da divisão. Assim a soma das amortizações é o principal.
     *
     * @return non-empty-list<array{number: int, amortization_cents: int, interest_cents: int, balance_cents: int}>
     *
     * @throws InvalidArgumentException
     */
    public static function build(AmortizationSystem $system, int $principalCents, int $monthlyRatePpm, int $installments): array
    {
        if ($principalCents < 1 || $monthlyRatePpm < 0 || $installments < 1) {
            throw new InvalidArgumentException('Informe principal, taxa e número de parcelas válidos.');
        }

        $payment = $system === AmortizationSystem::Price ? self::pricePayment($principalCents, $monthlyRatePpm, $installments) : 0;
        $balance = $principalCents;
        $schedule = [];

        for ($number = 1; $number <= $installments; $number++) {
            $interest = Rate::of($balance, $monthlyRatePpm);
            $amortization = match (true) {
                $number === $installments => $balance,
                $system === AmortizationSystem::Price => $payment - $interest,
                default => intdiv($principalCents, $installments),
            };
            $balance -= $amortization;

            if ($amortization < 1) {
                throw new InvalidArgumentException('Valor baixo demais para tantas parcelas.');
            }

            $schedule[] = ['number' => $number, 'amortization_cents' => $amortization, 'interest_cents' => $interest, 'balance_cents' => $balance];
        }

        return $schedule;
    }

    /**
     * P × i × (1 + i)^n ÷ ((1 + i)^n − 1), ao centavo.
     */
    private static function pricePayment(int $principalCents, int $monthlyRatePpm, int $installments): int
    {
        if ($monthlyRatePpm === 0) {
            return Rate::divide($principalCents, $installments);
        }

        $rate = bcdiv((string) $monthlyRatePpm, (string) Rate::ONE, 6);
        $growth = bcpow(bcadd($rate, '1', 6), (string) $installments, self::SCALE);
        $interest = bcmul(bcmul((string) $principalCents, $rate, self::SCALE), $growth, self::SCALE);

        return (int) bcround(bcdiv($interest, bcsub($growth, '1', self::SCALE), self::SCALE));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Cards;

use InvalidArgumentException;

final readonly class InstallmentPlan
{
    /** @var array<int, int> centavos por número de parcela, a partir de 1 */
    public array $installments;

    /**
     * O centavo que sobra da divisão vai na última parcela.
     *
     * @throws InvalidArgumentException
     */
    public function __construct(int $cents, int $count)
    {
        if ($count < 1 || $cents < $count) {
            throw new InvalidArgumentException('Cada parcela precisa de ao menos um centavo.');
        }

        $installments = array_fill(1, $count, intdiv($cents, $count));
        $installments[$count] += $cents % $count;
        $this->installments = $installments;
    }

    /**
     * Quanto sai de cada parcela num estorno, da última para a primeira. $returned é o que os estornos anteriores já
     * tiraram: este continua de onde eles pararam.
     *
     * @return array<int, int>
     */
    public function refund(int $returned, int $cents): array
    {
        $parts = [];

        foreach (array_reverse($this->installments, true) as $number => $installment) {
            $gone = min($installment, $returned);
            $part = min($installment - $gone, $cents);
            $returned -= $gone;
            $cents -= $part;

            if ($part > 0) {
                $parts[$number] = $part;
            }
        }

        return $parts;
    }
}

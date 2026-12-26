<?php

declare(strict_types=1);

namespace App\Domain\Loans;

use DateTimeImmutable;

final readonly class BankCalendar
{
    /** Dias a partir da Páscoa: segunda e terça de Carnaval, Sexta-Feira Santa e Corpus Christi. */
    private const array EASTER_HOLIDAYS = [-48, -47, -2, 60];

    /**
     * @param  list<string>  $fixedHolidays  mês e dia, como "12-25"
     */
    public function __construct(private array $fixedHolidays) {}

    /**
     * O primeiro dia com banco aberto, a partir da própria data.
     */
    public function onOrAfter(DateTimeImmutable $date): DateTimeImmutable
    {
        while (! $this->isBusinessDay($date)) {
            $date = $date->modify('+1 day');
        }

        return $date;
    }

    private function isBusinessDay(DateTimeImmutable $date): bool
    {
        if ((int) $date->format('N') > 5 || in_array($date->format('m-d'), $this->fixedHolidays, true)) {
            return false;
        }

        $easter = $this->easter((int) $date->format('Y'));

        foreach (self::EASTER_HOLIDAYS as $days) {
            if ($easter->modify("{$days} days")->format('Y-m-d') === $date->format('Y-m-d')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Algoritmo de Gauss para o calendário gregoriano, válido de 1900 a 2099. O easter_date() do PHP depende de uma
     * extensão que nem todo servidor tem.
     */
    private function easter(int $year): DateTimeImmutable
    {
        $moon = (19 * ($year % 19) + 24) % 30;
        $sunday = (2 * ($year % 4) + 4 * ($year % 7) + 6 * $moon + 5) % 7;
        $days = $moon + $sunday;

        if ($days === 35 || ($days === 34 && $moon === 28 && $year % 19 > 10)) {
            $days -= 7;
        }

        return new DateTimeImmutable("{$year}-03-22 +{$days} days");
    }
}

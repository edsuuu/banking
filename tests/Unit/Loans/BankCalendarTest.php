<?php

declare(strict_types=1);

namespace Tests\Unit\Loans;

use App\Domain\Loans\BankCalendar;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BankCalendarTest extends TestCase
{
    #[DataProvider('dates')]
    public function test_a_due_date_without_banks_waits_for_the_next_business_day(string $due, string $expected): void
    {
        $calendar = new BankCalendar(['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25']);

        $this->assertSame($expected, $calendar->onOrAfter(new DateTimeImmutable($due))->format('Y-m-d'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dates(): array
    {
        return [
            'dia útil' => ['2027-02-23', '2027-02-23'],
            'sábado' => ['2027-01-23', '2027-01-25'],
            'domingo' => ['2027-01-24', '2027-01-25'],
            'Natal, numa sexta' => ['2026-12-25', '2026-12-28'],
            'Ano Novo, numa sexta' => ['2027-01-01', '2027-01-04'],
            'segunda de Carnaval de 2027' => ['2027-02-08', '2027-02-10'],
            'sábado de Carnaval de 2028' => ['2028-02-26', '2028-03-01'],
            'Sexta-Feira Santa de 2027' => ['2027-03-26', '2027-03-29'],
            'Corpus Christi de 2027' => ['2027-05-27', '2027-05-28'],
            'Tiradentes, numa quarta' => ['2027-04-21', '2027-04-22'],
        ];
    }
}

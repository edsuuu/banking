<?php

declare(strict_types=1);

namespace Tests\Unit\Loans;

use App\Domain\Loans\AmortizationSchedule;
use App\Domain\Loans\AmortizationSystem;
use App\Domain\Loans\EffectiveCost;
use App\Domain\Loans\IofCalculator;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AmortizationScheduleTest extends TestCase
{
    /**
     * As tabelas saem de tests/fixtures/loans/gerar.py, que não usa nada deste sistema.
     */
    #[DataProvider('fixtures')]
    public function test_the_table_the_iof_and_the_cost_match_the_ones_made_outside(string $file): void
    {
        $expected = json_decode((string) file_get_contents(dirname(__DIR__, 2)."/fixtures/loans/{$file}.json"), true, flags: JSON_THROW_ON_ERROR);
        $schedule = AmortizationSchedule::build(AmortizationSystem::from($expected['system']), $expected['principal_cents'], $expected['monthly_rate_ppm'], count($expected['rows']));

        $this->assertSame(
            array_map(fn (array $row): array => [$row[0], $row[2], $row[3], $row[4]], $expected['rows']),
            array_map(array_values(...), $schedule),
        );

        $start = new DateTimeImmutable($expected['contracted_on']);
        $days = array_map(fn (array $row): int => (int) date_diff($start, new DateTimeImmutable($row[1]))->days, $expected['rows']);
        $iof = IofCalculator::calculate(array_map(fn (int $day, array $row): array => ['days' => $day, 'cents' => $row['amortization_cents']], $days, $schedule), 82, 3800, 365);

        $this->assertSame([$expected['iof_cents'], $expected['iof_additional_cents']], [$iof['daily_cents'] + $iof['additional_cents'], $iof['additional_cents']]);

        $cost = EffectiveCost::annualPpm(
            $expected['principal_cents'] - $expected['iof_cents'],
            array_map(fn (int $day, array $row): array => ['days' => $day, 'cents' => $row['amortization_cents'] + $row['interest_cents']], $days, $schedule),
        );

        $this->assertSame((int) str_replace('.', '', $expected['effective_cost']) * 100, $cost);
    }

    /**
     * @return list<array{string}>
     */
    public static function fixtures(): array
    {
        return [['price-12x'], ['sac-12x'], ['price-24x'], ['sac-24x'], ['price-7x'], ['sac-7x']];
    }

    public function test_the_installment_of_the_central_bank_example(): void
    {
        $first = AmortizationSchedule::build(AmortizationSystem::Price, 108000, 10000, 24)[0];

        $this->assertSame(5084, $first['amortization_cents'] + $first['interest_cents']);
    }

    public function test_the_amortizations_add_up_to_the_principal_in_two_hundred_combinations(): void
    {
        mt_srand(20261223);

        for ($combination = 1; $combination <= 200; $combination++) {
            $system = $combination % 2 === 0 ? AmortizationSystem::Price : AmortizationSystem::Sac;
            [$principal, $rate, $count] = [mt_rand(50_000, 5_000_000), mt_rand(0, 80_000), mt_rand(2, 48)];
            $schedule = AmortizationSchedule::build($system, $principal, $rate, $count);
            $case = "{$system->value} de {$principal} centavos a {$rate} ppm em {$count} vezes";

            $this->assertCount($count, $schedule, $case);
            $this->assertSame($principal, array_sum(array_column($schedule, 'amortization_cents')), $case);
            $this->assertSame(0, $schedule[$count - 1]['balance_cents'], $case);
            $this->assertGreaterThan(0, min(array_column($schedule, 'amortization_cents')), $case);

            $constant = array_map(fn (array $row): int => $system === AmortizationSystem::Sac ? $row['amortization_cents'] : $row['amortization_cents'] + $row['interest_cents'], array_slice($schedule, 0, -1));
            $this->assertCount(1, array_unique($constant), $case);
        }
    }

    public function test_an_interest_free_table_only_splits_the_principal(): void
    {
        foreach (AmortizationSystem::cases() as $system) {
            $schedule = AmortizationSchedule::build($system, 90000, 0, 6);

            $this->assertSame([15000, 0], [$schedule[0]['amortization_cents'], array_sum(array_column($schedule, 'interest_cents'))]);
        }
    }

    #[DataProvider('impossibleTables')]
    public function test_an_impossible_table_is_refused(AmortizationSystem $system, int $principal, int $rate, int $count): void
    {
        $this->expectException(InvalidArgumentException::class);

        AmortizationSchedule::build($system, $principal, $rate, $count);
    }

    /**
     * @return array<string, array{AmortizationSystem, int, int, int}>
     */
    public static function impossibleTables(): array
    {
        return [
            'sem principal' => [AmortizationSystem::Sac, 0, 29000, 12],
            'principal negativo' => [AmortizationSystem::Price, -100, 29000, 12],
            'nenhuma parcela' => [AmortizationSystem::Sac, 10000, 29000, 0],
            'taxa negativa' => [AmortizationSystem::Price, 10000, -1, 12],
            'menos de um centavo por parcela' => [AmortizationSystem::Sac, 11, 0, 12],
            'parcela que não cobre os juros' => [AmortizationSystem::Price, 48, 29000, 48],
        ];
    }

    public function test_the_iof_stops_at_365_days_and_rounds_once(): void
    {
        $capped = IofCalculator::calculate([['days' => 366, 'cents' => 1_000_000], ['days' => 900, 'cents' => 1_000_000]], 82, 3800, 365);

        $this->assertSame(['daily_cents' => 59860, 'additional_cents' => 7600], $capped);

        // Cada parcela sozinha dá 0,41 centavo e some; juntas dão 1,23.
        $this->assertSame(1, IofCalculator::calculate(array_fill(0, 3, ['days' => 1, 'cents' => 5000]), 82, 0, 365)['daily_cents']);
    }

    public function test_a_loan_without_interest_or_tax_costs_nothing(): void
    {
        $this->assertSame(0, EffectiveCost::annualPpm(90000, [['days' => 30, 'cents' => 45000], ['days' => 61, 'cents' => 45000]]));
    }
}

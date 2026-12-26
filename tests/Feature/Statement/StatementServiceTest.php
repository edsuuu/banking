<?php

declare(strict_types=1);

namespace Tests\Feature\Statement;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Wallet\Queries\StatementFilter;
use App\Services\Wallet\Queries\StatementService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class StatementServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    private StatementService $statement;

    private Wallet $wallet;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
        $this->statement = app(StatementService::class);
        $this->wallet = $this->walletOf($this->holderWithAccount('Marina Costa'));
        $this->bruno = $this->holderWithAccount('Bruno Dias');

        $this->deposit('2026-12-01', 50000);
        $this->transfer('2026-12-10', 10000);
        $this->deposit('2026-12-20', 700);
        $this->transfer('2026-12-20', 1);
        $this->deposit('2026-12-23', 4000);
    }

    /**
     * @param  list<int>  $amounts
     * @param  list<int>  $balances
     */
    #[DataProvider('periods')]
    public function test_the_period_closes_and_each_line_continues_the_balance(string $start, string $end, int $opening, int $closing, array $amounts, array $balances): void
    {
        $filter = $this->filter($start, $end);
        $summary = $this->statement->summary($this->wallet, $filter);
        $lines = $this->statement->lines($this->wallet, $filter)->get();

        $this->assertSame($opening, $summary['opening']);
        $this->assertSame($closing, $summary['closing']);
        $this->assertSame($summary['closing'], $summary['opening'] + $summary['credits'] - $summary['debits']);
        $this->assertSame($amounts, $lines->pluck('amount_cents')->all());
        $this->assertSame($balances, $lines->pluck('balance_after_cents')->all());
    }

    /**
     * @return array<string, array{string, string, int, int, list<int>, list<int>}>
     */
    public static function periods(): array
    {
        return [
            'tudo' => ['2026-12-01', '2026-12-23', 0, 44699, [4000, -1, 700, -10000, 50000], [44699, 40699, 40700, 40000, 50000]],
            'só o meio' => ['2026-12-10', '2026-12-20', 50000, 40699, [-1, 700, -10000], [40699, 40700, 40000]],
            'um dia' => ['2026-12-20', '2026-12-20', 40000, 40699, [-1, 700], [40699, 40700]],
            'sem movimento' => ['2026-12-11', '2026-12-19', 40000, 40000, [], []],
            'antes da conta' => ['2026-01-01', '2026-11-30', 0, 0, [], []],
        ];
    }

    public function test_direction_and_kind_only_choose_lines_and_do_not_change_the_balance_or_the_totals(): void
    {
        $all = $this->statement->summary($this->wallet, $this->filter('2026-12-10', '2026-12-23'));

        $credits = $this->filter('2026-12-10', '2026-12-23', direction: 'credit');
        $this->assertSame([[4000, 44699], [700, 40700]], $this->pairs($credits));
        $this->assertSame($all, $this->statement->summary($this->wallet, $credits));

        $this->assertSame([[-1, 40699], [-10000, 40000]], $this->pairs($this->filter('2026-12-10', '2026-12-23', direction: 'debit')));
        $this->assertSame([[-1, 40699], [-10000, 40000]], $this->pairs($this->filter('2026-12-10', '2026-12-23', kind: 'transfer')));
        $this->assertSame([], $this->pairs($this->filter('2026-12-10', '2026-12-23', direction: 'credit', kind: 'transfer')));
    }

    public function test_an_entry_dated_before_the_last_one_enters_on_its_own_day(): void
    {
        $this->deposit('2026-12-15', 300);

        $this->assertSame(
            [[4000, 44999], [-1, 40999], [700, 41000], [300, 40300]],
            $this->pairs($this->filter('2026-12-15', '2026-12-23')),
        );
        $this->assertSame(40000, $this->statement->summary($this->wallet, $this->filter('2026-12-15', '2026-12-23'))['opening']);
    }

    public function test_it_lists_only_the_kinds_this_account_has(): void
    {
        $this->assertSame(['deposit' => 'Depósito', 'transfer' => 'Transferência'], $this->statement->kinds($this->wallet));
        $this->assertSame([], $this->statement->kinds($this->walletOf($this->holderWithAccount('Sem Movimento'))));
    }

    /**
     * @return list<array{int, int}>
     */
    private function pairs(StatementFilter $filter): array
    {
        return array_values($this->statement->lines($this->wallet, $filter)->get()
            ->map(fn (LedgerEntry $entry): array => [$entry->amount_cents, $entry->balance_after_cents])->all());
    }

    private function filter(string $start, string $end, ?string $direction = null, ?string $kind = null): StatementFilter
    {
        return new StatementFilter(CarbonImmutable::parse($start), CarbonImmutable::parse($end), $direction, $kind);
    }

    private function deposit(string $date, int $cents): void
    {
        $this->travelTo("{$date} 10:00:00");
        app(WalletService::class)->deposit($this->wallet, $cents, "deposito-{$date}");
    }

    private function transfer(string $date, int $cents): void
    {
        $this->travelTo("{$date} 11:00:00");
        $confirmation = RecentConfirmation::from(now()->getTimestamp());
        $this->assertNotNull($confirmation);
        app(WalletService::class)->transfer($this->wallet, $this->walletOf($this->bruno), $cents, "transferencia-{$date}", $confirmation);
    }
}

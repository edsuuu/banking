<?php

declare(strict_types=1);

namespace Tests\Feature\Consortium;

use App\Exceptions\Consortium\ConsortiumException;
use App\Exceptions\Ledger\AccountNotOpenException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Exceptions\Wallet\WalletException;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Services\Bank\BusinessDate;
use App\Services\Consortium\ConsortiumService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ConsortiumServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithConsortium;

    private ConsortiumService $consortium;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2026-12-23');
        $this->consortium = app(ConsortiumService::class);
    }

    public function test_a_new_group_has_every_quota_free_and_the_rates_of_the_day(): void
    {
        $group = $this->openGroup(48, 24);
        config(['consortium.admin_fee_ppm' => 1]);

        $this->assertSame(range(1, 48), $group->quotas()->whereNull('wallet_id')->pluck('number')->all());
        $this->assertSame([150000, 30000], [$group->refresh()->admin_fee_ppm, $group->reserve_ppm]);
    }

    public function test_the_first_assembly_happens_within_ninety_days(): void
    {
        $this->assertRefused('90 dias', fn () => $this->openGroup(firstDueDate: '2027-03-23'));
        $this->assertRefused('90 dias', fn () => $this->openGroup(firstDueDate: '2026-12-21'));
        $this->assertSame('2027-03-23', $this->openGroup(firstDueDate: '2027-03-22')->assemblyDate(1)->toDateString());
    }

    public function test_the_due_date_never_falls_on_a_day_without_bank(): void
    {
        $group = $this->openGroup(firstDueDate: '2027-01-31');

        $this->assertSame(
            ['2027-02-01', '2027-03-01', '2027-03-31', '2027-04-30', '2027-05-31', '2027-06-30'],
            array_map(fn (int $number): string => $group->dueDate($number)->toDateString(), range(1, 6)),
        );
    }

    public function test_joining_takes_the_lowest_free_quota_and_charges_nothing(): void
    {
        $group = $this->openGroup();
        $this->join($group);
        $wallet = $this->newWallet();
        $quota = $this->join($group, $wallet);

        $this->assertSame([2, $wallet->id, '2026-12-23'], [$quota->number, $quota->wallet_id, $quota->joined_on?->toDateString()]);
        $this->assertSame(1000000, $this->balanceOf("customer:{$wallet->id}"));
        $this->assertSame([[1, '2027-01-14', 23600], [6, '2027-06-14', 23600]], array_map(
            fn (int $number): array => [$number, $this->installment($quota, $number)->due_date->toDateString(), $this->installment($quota, $number)->totalCents()],
            [1, 6],
        ));
        $this->assertSame(6, $quota->installments()->count());
    }

    public function test_who_joins_a_running_group_pays_the_same_total_in_the_assemblies_left(): void
    {
        $group = $this->openGroup();
        $this->join($group);
        $this->untilNextAssembly($group);
        $this->untilNextAssembly($group);
        $quota = $this->join($group);

        $this->assertSame([3, 4, 5, 6], $quota->installments->pluck('number')->all());
        $this->assertSame(self::CREDIT + 21600, $quota->installments->sum(fn (ConsortiumInstallment $installment): int => $installment->totalCents()));
        $this->assertSame(self::CREDIT, $quota->installments->sum('fund_cents'));
    }

    public function test_one_account_has_one_quota_in_each_group(): void
    {
        $group = $this->openGroup();
        $wallet = $this->newWallet();
        $this->join($group, $wallet);

        $this->assertRefused('Você já tem uma cota neste grupo.', fn () => $this->join($group, $wallet));
        $this->join($this->openGroup(name: 'Outro grupo'), $wallet);
        $this->assertSame(2, ConsortiumQuota::query()->where('wallet_id', $wallet->id)->count());
    }

    public function test_a_full_group_refuses_the_next_person(): void
    {
        $group = $this->openGroup(1);
        $this->join($group);

        $this->assertRefused('Não há mais cota livre', fn () => $this->join($group));
    }

    public function test_the_plan_that_changed_while_the_person_was_reading_asks_for_another_look(): void
    {
        $group = $this->openGroup();
        $wallet = $this->newWallet();
        $this->untilNextAssembly($group);

        $this->assertRefused('Confira de novo', fn () => $this->consortium->join($wallet, $group, 6));
        $this->assertSame(5, $this->consortium->join($wallet, $group, 5)->installments()->count());
    }

    public function test_nobody_joins_between_the_due_date_and_the_assembly_or_after_the_end(): void
    {
        $group = $this->openGroup(months: 1);
        app(BusinessDate::class)->advance(22);
        $this->assertRefused('a próxima assembleia é a última', fn () => $this->join($group));
        app(BusinessDate::class)->advance(1);
        $this->assertRefused('a próxima assembleia é a última', fn () => $this->join($group));

        $this->artisan('bank:run-day')->assertExitCode(0);
        $this->assertRefused('já encerrou', fn () => $this->consortium->join($this->newWallet(), $group, 0));
    }

    public function test_an_account_that_is_not_open_cannot_join(): void
    {
        $wallet = Wallet::query()->create(['business_id' => $this->holder()->business_id]);

        $this->expectException(AccountNotOpenException::class);

        $this->join($this->openGroup(), $wallet);
    }

    public function test_the_installment_is_split_between_fund_reserve_and_fee_and_paid_once(): void
    {
        $group = $this->openGroup();
        $quota = $this->join($group);
        $installment = $this->installment($quota, 1);

        $transaction = $this->consortium->pay($installment);
        $again = $this->consortium->pay($installment);

        $this->assertSame($transaction->id, $again->id);
        $this->assertSame(
            ['admin_fee_income' => 3000, "consortium_fund:{$group->id}" => 20000, "consortium_reserve:{$group->id}" => 600, "customer:{$quota->wallet_id}" => -23600],
            $this->legsOf("consortium-installment:{$installment->id}:payment"),
        );
        $this->assertSame(1000000 - 23600, $this->balanceOf("customer:{$quota->wallet_id}"));
        $this->assertSame('2026-12-23', $installment->refresh()->paid_on?->toDateString());
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_only_the_installment_of_the_next_assembly_can_be_paid_early(): void
    {
        $quota = $this->join($this->openGroup());

        $this->assertRefused('depois da assembleia 1', fn () => $this->consortium->pay($this->installment($quota, 2)));
    }

    public function test_without_balance_nothing_is_paid(): void
    {
        $quota = $this->join($this->openGroup(), $this->newWallet(23599));

        $this->assertThrows(fn () => $this->consortium->pay($this->installment($quota, 1)), InsufficientBalanceException::class);
        $this->assertFalse($this->installment($quota, 1)->isPaid());
        $this->assertSame(0, LedgerTransaction::query()->where('kind', 'consortium_installment')->count());
    }

    public function test_the_routine_debits_on_the_due_date_and_leaves_the_late_one_to_the_person(): void
    {
        $group = $this->openGroup();
        [$paying, $late] = [$this->join($group), $this->join($group, $this->newWallet(0))];

        $this->untilNextAssembly($group);
        $this->setBalance($late, 100000);
        app(BusinessDate::class)->advance(5);
        $this->artisan('bank:run-day')->assertExitCode(0);

        $this->assertSame('2027-01-14', $this->installment($paying, 1)->paid_on?->toDateString());
        $this->assertFalse($this->installment($late, 1)->isPaid());

        $this->consortium->pay($this->installment($late, 1));
        $this->assertSame(100000 - 23600, $this->balanceOf("customer:{$late->wallet_id}"));
    }

    public function test_the_group_needs_a_real_date_and_size(): void
    {
        $this->assertRefused('ao menos', fn () => $this->consortium->openGroup('Vazio', 120000, 6, 0, CarbonImmutable::parse('2027-01-14')));
        $this->assertRefused('ao menos', fn () => $this->consortium->openGroup('Sem prazo', 120000, 0, 6, CarbonImmutable::parse('2027-01-14')));
    }

    private function assertRefused(string $message, Closure $operation): void
    {
        $this->assertThrows($operation, fn (WalletException $exception): bool => $exception instanceof ConsortiumException && str_contains($exception->getMessage(), $message));
    }
}

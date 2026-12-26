<?php

declare(strict_types=1);

namespace Tests\Feature\Bank;

use App\Domain\Ledger\Posting;
use App\Events\BusinessDayStarted;
use App\Models\LedgerTransaction;
use App\Services\Bank\BusinessDate;
use App\Services\Ledger\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Concerns\WithLedgerAccounts;
use Tests\TestCase;

final class RunBankDayTest extends TestCase
{
    use RefreshDatabase;
    use WithLedgerAccounts;

    private BusinessDate $businessDate;

    private CarbonImmutable $start;

    /** @var list<string> */
    private array $startedDays = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->businessDate = app(BusinessDate::class);
        $this->start = $this->businessDate->today();
        Event::listen(BusinessDayStarted::class, function (BusinessDayStarted $event): void {
            $this->startedDays[] = $event->date->toDateString();
        });
    }

    public function test_every_skipped_day_runs_once_and_in_order(): void
    {
        $this->businessDate->advance(60);

        $this->artisan('bank:run-day')->assertExitCode(0);
        $this->artisan('bank:run-day')->assertExitCode(0);

        $this->assertSame($this->daysAhead(60), $this->startedDays);
        $this->assertSame($this->start->addDays(60)->toDateString(), $this->businessDate->today()->toDateString());
    }

    public function test_nothing_runs_when_no_day_was_skipped(): void
    {
        $this->artisan('bank:run-day')->assertExitCode(0);

        $this->assertSame([], $this->startedDays);
    }

    public function test_the_real_calendar_also_opens_days(): void
    {
        $this->travel(2)->days();

        $this->artisan('bank:run-day')->assertExitCode(0);

        $this->assertSame($this->daysAhead(2), $this->startedDays);
    }

    public function test_an_interrupted_routine_resumes_without_charging_twice(): void
    {
        $customer = $this->openAccount(10000);
        $fails = true;
        Event::listen(BusinessDayStarted::class, fn (BusinessDayStarted $event): LedgerTransaction => $this->dailyFee($customer, $event->date));
        Event::listen(BusinessDayStarted::class, function (BusinessDayStarted $event) use (&$fails): void {
            if ($fails && $event->date->equalTo($this->start->addDays(3))) {
                throw new RuntimeException('a máquina desligou');
            }
        });
        $this->businessDate->advance(5);

        $this->artisan('bank:run-day')->assertExitCode(1);
        $this->assertSame(9700, $this->balance($customer));

        $fails = false;
        $this->artisan('bank:run-day')->assertExitCode(0);

        $this->assertSame(9500, $this->balance($customer));
        $this->assertSame([...$this->daysAhead(3), ...array_slice($this->daysAhead(5), 2)], $this->startedDays);
        $this->assertSame($this->start->addDays(5)->toDateString(), $this->businessDate->today()->toDateString());
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_what_the_routine_posts_carries_the_date_of_that_day(): void
    {
        $customer = $this->openAccount(10000);
        Event::listen(BusinessDayStarted::class, fn (BusinessDayStarted $event): LedgerTransaction => $this->dailyFee($customer, $event->date));
        $this->businessDate->advance(3);

        $this->artisan('bank:run-day')->assertExitCode(0);

        $dates = DB::table('ledger_transactions')->where('kind', 'fee')->orderBy('id')->pluck('business_date')->all();
        $this->assertSame($this->daysAhead(3), $dates);
    }

    public function test_the_scheduler_runs_the_routine(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('bank:run-day')->assertExitCode(0);
    }

    private function dailyFee(string $customer, CarbonImmutable $date): LedgerTransaction
    {
        return app(LedgerService::class)->post("taxa-{$date->toDateString()}", 'fee', (new Posting)
            ->debit($customer, 100, 'Taxa do dia')
            ->credit('admin_fee_income', 100, 'Taxa do dia'));
    }

    /**
     * @return list<string>
     */
    private function daysAhead(int $count): array
    {
        return array_map(fn (int $day): string => $this->start->addDays($day)->toDateString(), range(1, $count));
    }
}

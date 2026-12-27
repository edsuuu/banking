<?php

declare(strict_types=1);

namespace Tests\Feature\Observability;

use App\Models\LedgerAccount;
use App\Services\Bank\BusinessDate;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\WithLedgerAccounts;
use Tests\TestCase;

final class HealthTest extends TestCase
{
    use RefreshDatabase;
    use WithLedgerAccounts;

    protected function setUp(): void
    {
        parent::setUp();

        (new RateLimiter(Cache::store('file')))->clear('health:127.0.0.1');
        $this->openAccount(5000);
    }

    public function test_a_healthy_bank_answers_only_ok(): void
    {
        $this->get('/saude')->assertOk()->assertExactJson(['status' => 'ok'])->assertCookieMissing(config('session.cookie'));
    }

    public function test_one_day_late_is_still_ok_and_two_is_not(): void
    {
        app(BusinessDate::class)->advance(1);
        $this->get('/saude')->assertOk();

        app(BusinessDate::class)->advance(1);
        $this->assertUnhealthy();
    }

    public function test_money_created_out_of_nothing_is_a_failure(): void
    {
        LedgerAccount::query()->where('code', 'settlement')->update(['balance_cents' => -4999]);

        $this->assertUnhealthy();
    }

    public function test_without_the_database_it_answers_failure_instead_of_an_error_page(): void
    {
        DB::shouldReceive('table')->andThrow(new RuntimeException('conexão recusada em 10.0.0.1'));

        $this->assertUnhealthy();
    }

    public function test_the_thirty_first_request_in_a_minute_waits(): void
    {
        foreach (range(1, 30) as $ignored) {
            $this->get('/saude')->assertOk();
        }

        $this->get('/saude')->assertStatus(429);
    }

    private function assertUnhealthy(): void
    {
        $this->get('/saude')->assertStatus(503)->assertExactJson(['status' => 'falha']);
    }
}

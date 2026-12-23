<?php

declare(strict_types=1);

namespace Tests\Feature\Wallet;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class WalletTestCommandTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    public function test_it_ends_where_it_started(): void
    {
        config(['banking.simulator' => true]);
        $user = $this->holderWithAccount('Marina Costa', 700);

        $this->artisan('wallet:test')->expectsOutputToContain('R$ 5.007,00')->assertExitCode(0);
        $this->artisan('wallet:test')->assertExitCode(0);

        $this->assertSame(700, $this->cents($user));
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_with_the_simulator_off_it_credits_nothing(): void
    {
        config(['banking.simulator' => false]);
        $this->holderWithAccount();

        $this->artisan('wallet:test')->assertExitCode(1);

        $this->assertDatabaseCount('ledger_transactions', 0);
    }
}

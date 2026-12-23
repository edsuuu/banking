<?php

declare(strict_types=1);

namespace Tests\Feature\Setup;

use App\Domain\Accounts\AccountNumber;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seed_opens_three_accounts_and_the_ledger_closes(): void
    {
        $this->seed();

        $numbers = Wallet::query()->whereNotNull('opened_at')->pluck('number');
        $this->assertCount(3, $numbers->unique());
        $numbers->each(fn (string $number) => $this->assertSame($number, AccountNumber::fromInput($number)->format()));

        $joao = User::query()->where('email', 'joao@example.com')->sole()->openWallet();
        $this->assertNotNull($joao);
        $this->assertSame(512050, app(WalletService::class)->getAvailableBalance($joao));
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_every_seeded_email_belongs_to_example_com(): void
    {
        $this->seed();

        $this->assertSame([], User::query()->pluck('email')->reject(fn (string $email): bool => str_ends_with($email, '@example.com'))->all());
    }
}

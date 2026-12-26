<?php

declare(strict_types=1);

namespace Tests\Feature\Setup;

use App\Domain\Accounts\AccountNumber;
use App\Models\ConsortiumAssembly;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumQuota;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seed_opens_the_accounts_and_the_ledger_closes(): void
    {
        $this->seed();

        $numbers = Wallet::query()->whereNotNull('opened_at')->pluck('number');
        $this->assertCount(3 + ConsortiumQuota::query()->whereNotNull('wallet_id')->count(), $numbers->unique());
        $numbers->each(fn (string $number) => $this->assertSame($number, AccountNumber::fromInput($number)->format()));

        $joao = User::query()->where('email', 'joao@example.com')->sole()->openWallet();
        $this->assertNotNull($joao);
        $this->assertSame(512050, app(WalletService::class)->getAvailableBalance($joao));
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_the_seed_has_a_running_consortium_and_one_being_formed(): void
    {
        $this->seed();

        $this->assertSame([5, 0], ConsortiumGroup::query()->orderBy('id')->pluck('held_assemblies')->all());
        $this->assertSame(5, ConsortiumQuota::query()->whereNull('wallet_id')->whereRelation('group', 'held_assemblies', 5)->count());
        $this->assertSame([1, 1, 1, 1, 1], ConsortiumAssembly::query()->orderBy('number')->pluck('overdue_count')->all());
        $this->assertSame([2 => 2, 3 => 2, 5 => 2], ConsortiumBid::query()->orderBy('assembly_number')->pluck('assembly_number')->countBy()->all());
        $this->artisan('bank:run-day')->assertExitCode(0);
    }

    public function test_every_seeded_email_belongs_to_example_com(): void
    {
        $this->seed();

        $this->assertSame([], User::query()->pluck('email')->reject(fn (string $email): bool => str_ends_with($email, '@example.com'))->all());
    }
}

<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Models\BankAccount;
use App\Models\Business;
use App\Models\LedgerAccount;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\Bank\BusinessDate;
use Tests\Concerns\WithHolders;
use Tests\Corrida\Scenarios\Accounts\OpenOnce;
use Tests\Corrida\Scenarios\Auth\ConfirmIdentity;
use Tests\Corrida\Scenarios\Auth\RegisterSameHolder;
use Tests\Corrida\Scenarios\Bank\RunDays;
use Tests\Corrida\Scenarios\Wallet\FinishWithdrawal;
use Tests\Corrida\Scenarios\Wallet\RequestWithdrawal;

final class AccountRaceTest extends RaceTestCase
{
    use WithHolders;

    private const int PROCESSES = 40;

    public function test_forty_withdrawals_never_hold_more_than_the_balance(): void
    {
        $marina = $this->holderWithBankAccount(50000);

        $outcomes = $this->outcomes($this->race(RequestWithdrawal::class, self::PROCESSES, [
            'wallet_id' => $this->walletOf($marina)->id,
            'cents' => 10000,
            'keys' => array_map(fn (int $index): string => "saque-{$index}", range(0, self::PROCESSES - 1)),
        ]));

        $this->assertEquals(['feita' => 5, 'sem saldo' => self::PROCESSES - 5], $outcomes);
        $this->assertSame([0, 50000], [$this->cents($marina), $this->cents($marina, 'held')]);
        $this->assertSame(5, WithdrawalRequest::query()->count());
        $this->assertLedgerCloses();
    }

    public function test_the_same_request_in_forty_processes_is_one_withdrawal(): void
    {
        $marina = $this->holderWithBankAccount(50000);

        $results = $this->race(RequestWithdrawal::class, self::PROCESSES, [
            'wallet_id' => $this->walletOf($marina)->id,
            'cents' => 10000,
            'keys' => array_fill(0, self::PROCESSES, 'mesma'),
        ]);

        $this->assertCount(1, array_unique(array_column($results, 'withdrawal_id')));
        $this->assertSame([40000, 10000], [$this->cents($marina), $this->cents($marina, 'held')]);
        $this->assertLedgerCloses();
    }

    public function test_a_disputed_withdrawal_ends_only_one_way(): void
    {
        $marina = $this->holderWithBankAccount(50000);
        $walletId = $this->walletOf($marina)->id;
        // O segundo saque deixa saldo retido: sem o UPDATE condicional, a disputa tomaria o dinheiro dele.
        [$first] = $this->race(RequestWithdrawal::class, 1, ['wallet_id' => $walletId, 'cents' => 10000, 'keys' => ['a']]);
        $this->race(RequestWithdrawal::class, 1, ['wallet_id' => $walletId, 'cents' => 30000, 'keys' => ['b']]);

        $this->race(FinishWithdrawal::class, 30, ['withdrawal_id' => $first['withdrawal_id']]);

        $status = WithdrawalRequest::query()->findOrFail($first['withdrawal_id'])->status;
        $this->assertContains($status, ['completed', 'failed', 'cancelled']);
        $this->assertSame([$status === 'completed' ? 10000 : 20000, 30000], [$this->cents($marina), $this->cents($marina, 'held')]);
        $this->assertSame(1, LedgerTransaction::query()->whereIn('kind', ['withdrawal', 'withdrawal_release'])->count());
        $this->assertLedgerCloses();
    }

    public function test_twenty_openings_give_one_account_and_one_number(): void
    {
        $user = $this->holder();

        $numbers = array_column($this->race(OpenOnce::class, 20, ['user_id' => $user->id, 'address' => self::ADDRESS]), 'outcome');

        $this->assertSame([$this->walletOf($user)->number], array_values(array_unique($numbers)));
        // As três da pessoa e as oito do banco, que nascem com a primeira conta aberta.
        $this->assertSame([3, 10], [LedgerAccount::query()->whereNotNull('wallet_id')->count(), LedgerAccount::query()->whereNull('wallet_id')->count()]);
        $this->assertDatabaseCount('addresses', 1);
    }

    public function test_the_same_document_in_twenty_registrations_is_one_person(): void
    {
        $outcomes = $this->outcomes($this->race(RegisterSameHolder::class, 20, []));

        $this->assertEquals(['cadastrou' => 1, 'recusado' => 19], $outcomes);
        $this->assertSame([1, 1], [User::query()->count(), Business::query()->count()]);
    }

    public function test_the_day_routine_in_ten_processes_charges_each_day_once(): void
    {
        $customer = $this->openAccount(10000);
        $businessDate = app(BusinessDate::class);
        $start = $businessDate->today();
        $businessDate->advance(15);

        $this->assertEquals(['0' => 10], $this->outcomes($this->race(RunDays::class, 10, ['customer' => $customer])));

        $this->assertSame(10000 - 15 * 100, $this->balance($customer));
        $this->assertDatabaseHas('bank_settings', ['last_run_date' => $start->addDays(15)->toDateString()]);
        $this->assertLedgerCloses();
    }

    public function test_forty_simultaneous_confirmations_try_only_five_times(): void
    {
        $outcomes = $this->outcomes($this->race(ConfirmIdentity::class, self::PROCESSES, ['user_id' => $this->holder()->id]));

        $this->assertEquals(['passou' => 5, '429' => self::PROCESSES - 5], $outcomes);
    }

    private function holderWithBankAccount(int $openingCents): User
    {
        $user = $this->holderWithAccount('Marina Costa', $openingCents);

        BankAccount::query()->create([
            'business_id' => $user->business_id,
            'bank_code' => '001',
            'bank_name' => 'Banco do Brasil',
            'agency' => '1234',
            'account' => '56789-0',
            'holder_name' => $user->name,
            'holder_document' => '52998224725',
            'is_active' => true,
        ]);

        return $user;
    }
}

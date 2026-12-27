<?php

declare(strict_types=1);

namespace Tests\Feature\Accounts;

use App\Domain\Accounts\AccountNumber;
use App\Domain\Ledger\Posting;
use App\Exceptions\Ledger\AccountNotOpenException;
use App\Exceptions\Wallet\WalletException;
use App\Models\Address;
use App\Models\Business;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Ledger\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class OpenAccountTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    public function test_opening_gives_branch_number_and_the_three_ledger_accounts(): void
    {
        $wallet = app(OpenAccount::class)->open($this->holder(), self::ADDRESS);

        $this->assertTrue($wallet->isOpen());
        $this->assertSame('0001', $wallet->branch);
        $this->assertSame(AccountNumber::fromInput((string) $wallet->number)->format(), $wallet->number);
        $this->assertSame(
            ["customer:{$wallet->id}", "held:{$wallet->id}", "pending:{$wallet->id}"],
            LedgerAccount::query()->where('wallet_id', $wallet->id)->orderBy('code')->pluck('code')->all(),
        );
        $this->assertDatabaseHas('addresses', ['business_id' => $wallet->business_id, 'street' => 'Avenida Paulista', 'is_primary' => true]);
    }

    public function test_the_accounts_of_the_bank_are_born_with_the_first_customer(): void
    {
        app(OpenAccount::class)->open($this->holder(), self::ADDRESS);

        $this->assertSame(
            ['admin_fee_income', 'agreements_receivable', 'discounts_granted', 'dispute_losses', 'disputes_provisional', 'interest_income', 'iof_payable', 'late_fee_income', 'loans_receivable', 'settlement'],
            LedgerAccount::query()->whereNull('wallet_id')->where('allow_negative', 1)->orderBy('code')->pluck('code')->all(),
        );
    }

    public function test_opening_again_changes_nothing(): void
    {
        $user = $this->holder();
        $first = app(OpenAccount::class)->open($user, self::ADDRESS);

        $this->travel(1)->hours();
        $second = app(OpenAccount::class)->open($user, [...self::ADDRESS, 'street' => 'Rua Trocada']);

        $this->assertSame($first->number, $second->number);
        $this->assertTrue($first->opened_at?->equalTo($second->opened_at) ?? false);
        $this->assertSame(1, Wallet::query()->count());
        $this->assertSame(3, LedgerAccount::query()->whereNotNull('wallet_id')->count());
        $this->assertSame('Avenida Paulista', Address::query()->sole()->street);
    }

    public function test_a_wallet_from_before_the_ledger_becomes_the_account(): void
    {
        $user = $this->holder();
        $old = Wallet::query()->create(['business_id' => $user->business_id]);

        $wallet = app(OpenAccount::class)->open($user, self::ADDRESS);

        $this->assertSame($old->id, $wallet->id);
        $this->assertTrue($wallet->isOpen());
    }

    public function test_a_wallet_without_opening_receives_no_money(): void
    {
        $wallet = Wallet::query()->create(['business_id' => $this->holder()->business_id]);

        $this->expectException(AccountNotOpenException::class);

        app(LedgerService::class)->post('k', 'deposit', (new Posting)
            ->debit('settlement', 100, 'Depósito')
            ->credit("customer:{$wallet->id}", 100, 'Depósito'));
    }

    public function test_an_incomplete_registration_opens_nothing(): void
    {
        $user = User::factory()->create(['business_id' => Business::query()->create()->id, 'document' => null, 'phone' => null]);

        try {
            app(OpenAccount::class)->open($user, self::ADDRESS);
            $this->fail('A conta abriu sem documento.');
        } catch (WalletException $exception) {
            $this->assertStringContainsString('cadastro', $exception->getMessage());
        }

        $this->assertDatabaseCount('wallets', 0);
        $this->assertDatabaseCount('ledger_accounts', 0);
    }

    public function test_the_holder_is_the_company_when_there_is_one(): void
    {
        $person = $this->holder('Marina Costa');
        $company = $this->holder('Bruno Dias', '12.345.678/0001-95');
        $company->business?->update(['tax_id' => '12.345.678/0001-95', 'legal_name' => 'Padaria Boa Massa LTDA']);

        $this->assertSame('Marina Costa', $person->business?->holderName());
        $this->assertSame('Padaria Boa Massa LTDA', $company->business?->holderName());
    }
}

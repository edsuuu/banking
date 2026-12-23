<?php

declare(strict_types=1);

namespace Tests\Feature\Ledger;

use App\Domain\Ledger\AccountKind;
use App\Domain\Ledger\Posting;
use App\Models\Business;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Services\Ledger\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BankAuditTest extends TestCase
{
    use RefreshDatabase;

    private LedgerAccount $customer;

    private LedgerAccount $settlement;

    protected function setUp(): void
    {
        parent::setUp();

        $wallet = Wallet::query()->create(['business_id' => Business::query()->create()->id]);
        $this->customer = LedgerAccount::query()->create(['code' => "customer:{$wallet->id}", 'kind' => AccountKind::Customer, 'wallet_id' => $wallet->id]);

        foreach (['deposito-1', 'deposito-2'] as $key) {
            app(LedgerService::class)->post($key, 'deposit', (new Posting)
                ->debit('settlement', 5000, 'Depósito')
                ->credit($this->customer->code, 5000, 'Depósito'));
        }

        $this->settlement = LedgerAccount::query()->where('code', 'settlement')->sole();
    }

    public function test_a_healthy_ledger_passes(): void
    {
        $this->artisan('bank:audit')
            ->expectsOutputToContain('2 lançamentos conferidos')
            ->assertExitCode(0);
    }

    public function test_an_empty_ledger_passes(): void
    {
        DB::unprepared('DROP TRIGGER ledger_entries_no_delete; DROP TRIGGER ledger_transactions_no_delete;');
        LedgerEntry::query()->delete();
        LedgerTransaction::query()->delete();
        LedgerAccount::query()->delete();

        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_reports_a_transaction_that_does_not_close(): void
    {
        $transaction = $this->bareTransaction();
        $this->entry($transaction, $this->customer, 700, 10700);
        $this->setBalance($this->customer, 10700);

        $this->assertViolation("lançamento {$transaction->id} não fecha em zero: sobra R$ 7,00");
    }

    public function test_reports_a_transaction_without_entries(): void
    {
        $transaction = $this->bareTransaction();

        $this->assertViolation("lançamento {$transaction->id} não tem partidas");
    }

    public function test_reports_money_created_out_of_nothing(): void
    {
        $this->setBalance($this->settlement, -9999);

        $this->assertViolation('a soma de todos os saldos deveria ser zero e é R$ 0,01');
    }

    public function test_reports_a_stored_balance_that_is_not_the_sum_of_the_entries(): void
    {
        $this->setBalance($this->customer, 10100);
        $this->setBalance($this->settlement, -10100);

        $this->assertViolation("conta {$this->customer->code} guarda R$ 101,00 e as partidas somam R$ 100,00");
    }

    public function test_reports_a_wrong_running_balance(): void
    {
        DB::unprepared('DROP TRIGGER ledger_entries_no_update');
        $entry = LedgerEntry::query()->where('ledger_account_id', $this->customer->id)->orderBy('id')->firstOrFail();
        LedgerEntry::query()->whereKey($entry->id)->update(['balance_after_cents' => 4999]);

        $this->assertViolation("partida {$entry->id} mostra saldo R$ 49,99 e o corrido é R$ 50,00");
    }

    public function test_reports_a_negative_customer_even_if_the_account_was_marked_to_allow_it(): void
    {
        $this->customer->update(['allow_negative' => true]);
        app(LedgerService::class)->post('estouro', 'withdrawal', (new Posting)
            ->debit($this->customer->code, 10001, 'Saque')
            ->credit('settlement', 10001, 'Saque'));

        $this->assertViolation("conta {$this->customer->code} está negativa: -R$ 0,01");
    }

    private function assertViolation(string $message): void
    {
        $this->artisan('bank:audit')
            ->expectsOutputToContain($message)
            ->assertExitCode(1);
    }

    private function setBalance(LedgerAccount $account, int $cents): void
    {
        LedgerAccount::query()->whereKey($account->id)->update(['balance_cents' => $cents]);
    }

    private function bareTransaction(): LedgerTransaction
    {
        return LedgerTransaction::query()->create([
            'idempotency_key' => 'por-fora',
            'kind' => 'adjustment',
            'fingerprint' => str_repeat('0', 64),
            'business_date' => now()->toDateString(),
        ]);
    }

    private function entry(LedgerTransaction $transaction, LedgerAccount $account, int $cents, int $balanceAfter): void
    {
        LedgerEntry::query()->create([
            'ledger_transaction_id' => $transaction->id,
            'ledger_account_id' => $account->id,
            'amount_cents' => $cents,
            'balance_after_cents' => $balanceAfter,
            'memo' => 'Por fora',
        ]);
    }
}

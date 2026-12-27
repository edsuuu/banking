<?php

declare(strict_types=1);

namespace Tests\Feature\Ledger;

use App\Domain\Cards\CardStatus;
use App\Domain\Ledger\Posting;
use App\Domain\Money;
use App\Models\Card;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Services\Ledger\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\WithLedgerAccounts;
use Tests\TestCase;

final class BankAuditTest extends TestCase
{
    use RefreshDatabase;
    use WithLedgerAccounts;

    private LedgerAccount $customer;

    private LedgerAccount $settlement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = LedgerAccount::query()->where('code', $this->openAccount(5000))->sole();

        app(LedgerService::class)->post('deposito-2', 'deposit', (new Posting)
            ->debit('settlement', 5000, 'Depósito')
            ->credit($this->customer->code, 5000, 'Depósito'));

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
        $this->dropTrigger('ledger_entries', 'delete');
        $this->dropTrigger('ledger_transactions', 'delete');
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

    // A conta de liquidação soma o dinheiro de todos, então passa do maior saldo que uma pessoa pode ter.
    public function test_reports_an_internal_account_above_the_highest_balance_of_a_person(): void
    {
        $this->openAccount(Money::MAX_CENTS);
        $this->artisan('bank:audit')->assertExitCode(0);

        $this->setBalance($this->settlement, -Money::MAX_CENTS - 9999);

        $this->assertViolation('conta settlement guarda -1000000000009998 centavos e as partidas somam -1000000000009999 centavos');
    }

    public function test_reports_a_wrong_running_balance(): void
    {
        $this->dropTrigger('ledger_entries', 'update');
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

    public function test_reports_a_card_whose_used_limit_does_not_match(): void
    {
        $card = Card::query()->create(['wallet_id' => $this->customer->wallet_id, 'last4' => '1234', 'status' => CardStatus::Active, 'limit_cents' => 500000, 'closing_day' => 10]);
        $this->artisan('bank:audit')->assertExitCode(0);

        Card::query()->whereKey($card->id)->update(['used_cents' => 25000]);

        $this->assertViolation("cartão {$card->id} guarda R$ 250,00 em uso e o certo é R$ 0,00");
    }

    private function dropTrigger(string $table, string $operation): void
    {
        DB::unprepared(DB::getDriverName() === 'pgsql'
            ? "DROP TRIGGER {$table}_append_only ON {$table}"
            : "DROP TRIGGER {$table}_no_{$operation}");
    }

    private function assertViolation(string $message): void
    {
        $this->artisan('bank:audit')
            ->expectsOutputToContain($message)
            ->assertExitCode(1);
    }

    public function test_without_the_cache_the_answer_is_still_the_one_of_the_books(): void
    {
        Cache::shouldReceive('forever')->andThrow(new RuntimeException('cache fora do ar'));

        $this->artisan('bank:audit')->expectsOutputToContain('O livro-caixa fecha.')->assertExitCode(0);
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

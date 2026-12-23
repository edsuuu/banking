<?php

declare(strict_types=1);

namespace Tests\Corrida;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Travas do próprio banco. Fica nesta suíte porque ela roda em SQLite e em PostgreSQL.
 */
final class LedgerConstraintsTest extends RaceTestCase
{
    public function test_a_written_entry_can_never_be_changed_or_deleted(): void
    {
        $this->openAccount(10000);

        foreach (['ledger_entries' => ['amount_cents' => 1], 'ledger_transactions' => ['kind' => 'fee']] as $table => $change) {
            $this->assertDatabaseRefuses("{$table} so aceita acrescimo", fn (): int => DB::table($table)->update($change));
            $this->assertDatabaseRefuses("{$table} so aceita acrescimo", fn (): int => DB::table($table)->delete());
        }

        $this->assertLedgerCloses();
    }

    public function test_the_database_refuses_a_negative_customer(): void
    {
        $account = $this->openAccount(10000);

        $this->assertDatabaseRefuses('ledger_accounts_balance_check', fn (): int => DB::table('ledger_accounts')->where('code', $account)->update(['balance_cents' => -1]));

        $this->assertSame(10000, $this->balance($account));
    }

    public function test_the_database_refuses_an_entry_of_zero(): void
    {
        $this->openAccount(10000);
        $entry = (array) DB::table('ledger_entries')->first();
        $other = DB::table('ledger_transactions')->insertGetId(['idempotency_key' => 'outra', 'kind' => 'fee', 'fingerprint' => str_repeat('0', 64), 'business_date' => '2026-01-01']);

        $this->assertDatabaseRefuses('ledger_entries_amount_check', fn (): bool => DB::table('ledger_entries')->insert([
            ...array_diff_key($entry, ['id' => true]),
            'ledger_transaction_id' => $other,
            'amount_cents' => 0,
        ]));
    }

    private function assertDatabaseRefuses(string $reason, callable $statement): void
    {
        try {
            $statement();
        } catch (QueryException $exception) {
            $this->assertStringContainsString($reason, $exception->getMessage());

            return;
        }

        $this->fail("O banco aceitou o que deveria recusar: {$reason}.");
    }
}

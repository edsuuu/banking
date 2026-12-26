<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // O Blueprint não cria CHECK, e o SQLite não aceita acrescentar CHECK depois: por isso o SQL à mão.
    public function up(): void
    {
        [$id, $reference, $json, $options] = match (DB::getDriverName()) {
            'sqlite' => ['INTEGER PRIMARY KEY AUTOINCREMENT', 'INTEGER', 'TEXT', ''],
            'pgsql' => ['BIGSERIAL PRIMARY KEY', 'BIGINT', 'JSONB', ''],
            'mysql', 'mariadb' => ['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'BIGINT UNSIGNED', 'JSON', 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin'],
            default => throw new RuntimeException('O livro-caixa só foi escrito para SQLite, PostgreSQL e MySQL.'),
        };

        DB::statement(<<<SQL
            CREATE TABLE ledger_accounts (
                id {$id},
                code VARCHAR(80) NOT NULL,
                kind VARCHAR(40) NOT NULL,
                wallet_id {$reference} NULL,
                allow_negative SMALLINT NOT NULL DEFAULT 0,
                balance_cents BIGINT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NULL,
                updated_at TIMESTAMP NULL,
                CONSTRAINT ledger_accounts_code_unique UNIQUE (code),
                CONSTRAINT ledger_accounts_wallet_id_foreign FOREIGN KEY (wallet_id) REFERENCES wallets (id),
                CONSTRAINT ledger_accounts_balance_check CHECK (allow_negative = 1 OR balance_cents >= 0)
            ) {$options}
            SQL);

        DB::statement(<<<SQL
            CREATE TABLE ledger_transactions (
                id {$id},
                idempotency_key VARCHAR(191) NOT NULL,
                kind VARCHAR(40) NOT NULL,
                fingerprint CHAR(64) NOT NULL,
                business_date DATE NOT NULL,
                reverses_id {$reference} NULL,
                metadata {$json} NULL,
                created_at TIMESTAMP NULL,
                CONSTRAINT ledger_transactions_idempotency_key_unique UNIQUE (idempotency_key),
                CONSTRAINT ledger_transactions_reverses_id_foreign FOREIGN KEY (reverses_id) REFERENCES ledger_transactions (id)
            ) {$options}
            SQL);

        DB::statement(<<<SQL
            CREATE TABLE ledger_entries (
                id {$id},
                ledger_transaction_id {$reference} NOT NULL,
                ledger_account_id {$reference} NOT NULL,
                amount_cents BIGINT NOT NULL,
                balance_after_cents BIGINT NOT NULL,
                memo TEXT NOT NULL,
                CONSTRAINT ledger_entries_transaction_account_unique UNIQUE (ledger_transaction_id, ledger_account_id),
                CONSTRAINT ledger_entries_transaction_id_foreign FOREIGN KEY (ledger_transaction_id) REFERENCES ledger_transactions (id),
                CONSTRAINT ledger_entries_account_id_foreign FOREIGN KEY (ledger_account_id) REFERENCES ledger_accounts (id),
                CONSTRAINT ledger_entries_amount_check CHECK (amount_cents <> 0)
            ) {$options}
            SQL);

        DB::statement('CREATE INDEX ledger_accounts_wallet_id_index ON ledger_accounts (wallet_id)');
        DB::statement('CREATE INDEX ledger_transactions_business_date_index ON ledger_transactions (business_date)');
        DB::statement('CREATE INDEX ledger_transactions_reverses_id_index ON ledger_transactions (reverses_id)');
        DB::statement('CREATE INDEX ledger_entries_account_statement_index ON ledger_entries (ledger_account_id, id)');

        foreach (['ledger_transactions', 'ledger_entries'] as $table) {
            $this->refuseChanges($table);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_transactions');
        Schema::dropIfExists('ledger_accounts');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS ledger_append_only()');
        }
    }

    private function refuseChanges(string $table): void
    {
        $message = "{$table} so aceita acrescimo";

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                CREATE OR REPLACE FUNCTION ledger_append_only() RETURNS trigger AS $$
                BEGIN RAISE EXCEPTION '% so aceita acrescimo', TG_TABLE_NAME; END;
                $$ LANGUAGE plpgsql
                SQL);
            DB::statement("CREATE TRIGGER {$table}_append_only BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION ledger_append_only()");

            return;
        }

        foreach (['update', 'delete'] as $operation) {
            $body = DB::getDriverName() === 'sqlite'
                ? "BEGIN SELECT RAISE(ABORT, '{$message}'); END"
                : "FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'";

            DB::unprepared("CREATE TRIGGER {$table}_no_{$operation} BEFORE {$operation} ON {$table} {$body}");
        }
    }
};

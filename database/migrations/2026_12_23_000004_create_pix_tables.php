<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TRANSACTION_TYPES = ['pix' => 'Pix', 'pix_refund' => 'Devolução de Pix'];

    // O identificador fim a fim diferencia maiúsculas. No MySQL só a colação binária faz isso; SQLite e PostgreSQL já fazem.
    private const string BINARY = 'utf8mb4_bin';

    private const string REFUND_CHECK = 'check (refunded_cents between 0 and amount_cents)';

    // O Blueprint não cria CHECK. O MySQL recusa CHECK de coluna que cita outra coluna; o SQLite não aceita acrescentar depois.
    public function up(): void
    {
        $isMysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('pix_keys', function (Blueprint $table): void {
            $table->collation(self::BINARY);
            $table->id();
            $table->foreignId('wallet_id')->index()->constrained();
            $table->string('type', 10);
            $table->string('key', 77)->unique();
            $table->timestamps();
        });

        Schema::create('pix_payments', function (Blueprint $table) use ($isMysql): void {
            $table->collation(self::BINARY);
            $table->id();
            $table->char('end_to_end_id', 32)->unique();
            $table->foreignId('ledger_transaction_id')->unique()->constrained();

            foreach (['payer', 'receiver'] as $side) {
                $table->foreignId("{$side}_wallet_id")->nullable()->index()->constrained('wallets');
                $table->string("{$side}_name");
                $table->string("{$side}_document", 20);
                $table->string("{$side}_institution", 80);
            }

            $table->string('key', 77)->nullable();
            $table->string('origin', 10);
            $table->string('txid', 25)->nullable();
            $table->string('description', 140)->nullable();
            $table->bigInteger('amount_cents');
            $table->rawColumn('refunded_cents', $isMysql ? 'bigint default 0' : 'bigint default 0 '.self::REFUND_CHECK);
            $table->timestamps();
        });

        if ($isMysql) {
            DB::statement('alter table pix_payments add constraint pix_payments_refunded_check '.self::REFUND_CHECK);
        }

        Schema::create('pix_refunds', function (Blueprint $table): void {
            $table->collation(self::BINARY);
            $table->id();
            $table->foreignId('pix_payment_id')->index()->constrained();
            $table->foreignId('ledger_transaction_id')->unique()->constrained();
            $table->char('return_id', 32)->unique();
            $table->bigInteger('amount_cents');
            $table->string('description', 140)->nullable();
            $table->timestamps();
        });

        Schema::create('pix_limits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_id')->constrained();
            $table->string('period', 20);
            $table->bigInteger('cents');
            $table->bigInteger('pending_cents')->nullable();
            $table->dateTime('effective_at')->nullable();
            $table->timestamps();
            $table->unique(['wallet_id', 'period']);
        });

        Schema::create('pix_limit_usages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_id')->constrained();
            $table->string('period', 20);
            $table->date('day');
            $table->bigInteger('used_cents')->default(0);
            $table->unique(['wallet_id', 'period', 'day']);
        });

        foreach (self::TRANSACTION_TYPES as $code => $label) {
            DB::table('transaction_types')->insert(['code' => $code, 'label' => $label, 'direction' => 'neutral', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('transaction_types')->whereIn('code', array_keys(self::TRANSACTION_TYPES))->delete();

        foreach (['pix_limit_usages', 'pix_limits', 'pix_refunds', 'pix_payments', 'pix_keys'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

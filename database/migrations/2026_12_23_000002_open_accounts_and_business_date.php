<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TRANSACTION_TYPES = [
        'transfer' => ['Transferência', 'neutral'],
        'hold' => ['Valor retido', 'debit'],
        'hold_release' => ['Valor liberado', 'credit'],
        'withdrawal_hold' => ['Saque solicitado', 'debit'],
        'withdrawal_release' => ['Saque devolvido', 'credit'],
        'pending_deposit' => ['Depósito a liberar', 'neutral'],
        'pending_release' => ['Depósito liberado', 'credit'],
    ];

    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table): void {
            $table->string('branch', 4)->nullable();
            $table->string('number', 20)->nullable()->unique();
            $table->timestamp('opened_at')->nullable();
        });

        foreach (['wallet_holds', 'withdrawal_requests'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->bigInteger('amount_cents')->nullable();
                $table->foreignId('ledger_transaction_id')->nullable()->unique()->constrained();
            });
        }

        Schema::create('bank_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('day_offset')->default(0);
            $table->date('last_run_date');
        });

        DB::table('bank_settings')->insert(['last_run_date' => now()->toDateString()]);

        foreach (self::TRANSACTION_TYPES as $code => [$label, $direction]) {
            DB::table('transaction_types')->insert(['code' => $code, 'label' => $label, 'direction' => $direction, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('transaction_types')->whereIn('code', array_keys(self::TRANSACTION_TYPES))->delete();
        Schema::dropIfExists('bank_settings');

        foreach (['withdrawal_requests', 'wallet_holds'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropForeign(['ledger_transaction_id']);
                $table->dropUnique(['ledger_transaction_id']);
                $table->dropColumn(['amount_cents', 'ledger_transaction_id']);
            });
        }

        Schema::table('wallets', function (Blueprint $table): void {
            $table->dropUnique(['number']);
            $table->dropColumn(['branch', 'number', 'opened_at']);
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TRANSACTION_TYPES = [
        'card_dispute_provisional' => ['Crédito provisório de compra contestada', 'credit'],
        'card_dispute_won' => ['Contestação de compra a favor do cliente', 'credit'],
        'card_dispute_lost' => ['Crédito provisório desfeito', 'debit'],
    ];

    // Uma contestação por compra, para sempre: é o índice único que garante.
    public function up(): void
    {
        Schema::create('card_disputes', function (Blueprint $table): void {
            $table->id();
            $table->string('protocol', 20)->unique();
            $table->foreignId('card_purchase_id')->unique()->constrained();
            $table->string('reason', 30);
            $table->text('description')->nullable();
            $table->bigInteger('amount_cents');
            $table->string('status', 20);
            $table->date('due_on');
            $table->foreignId('provisional_transaction_id')->unique()->constrained('ledger_transactions');
            $table->foreignId('result_transaction_id')->nullable()->unique()->constrained('ledger_transactions');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });

        foreach (self::TRANSACTION_TYPES as $code => [$label, $direction]) {
            DB::table('transaction_types')->insert(['code' => $code, 'label' => $label, 'direction' => $direction, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('card_disputes');
        DB::table('transaction_types')->whereIn('code', array_keys(self::TRANSACTION_TYPES))->delete();
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fraud_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_id')->constrained();
            // A mesma chave que a operação usa no livro-caixa.
            $table->string('request_key', 191);
            $table->string('operation', 20);
            $table->bigInteger('amount_cents');
            // Texto, e não JSON: o banco que reordena as chaves faria o reenvio parecer outro pedido.
            $table->text('payload');
            $table->unsignedSmallInteger('score');
            $table->text('hits');
            $table->string('status', 20);
            $table->foreignId('wallet_hold_id')->nullable()->unique()->constrained();
            $table->date('expires_on')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('result_transaction_id')->nullable()->unique()->constrained('ledger_transactions');
            $table->timestamps();
            $table->unique(['wallet_id', 'request_key']);
            $table->index(['status', 'expires_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fraud_reviews');
    }
};

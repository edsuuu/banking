<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Um caso por Pix, para sempre: é o índice único que garante.
    public function up(): void
    {
        Schema::create('pix_med_cases', function (Blueprint $table): void {
            $table->id();
            $table->string('protocol', 20)->unique();
            $table->foreignId('pix_payment_id')->unique()->constrained();
            $table->foreignId('payer_wallet_id')->constrained('wallets');
            $table->foreignId('receiver_wallet_id')->constrained('wallets');
            $table->string('situation', 30);
            $table->text('description')->nullable();
            $table->bigInteger('requested_cents');
            $table->foreignId('account_block_id')->nullable()->unique()->constrained();
            $table->string('status', 20);
            $table->date('analysis_due_on');
            $table->bigInteger('refunded_cents')->default(0);
            $table->foreignId('pix_refund_id')->nullable()->unique()->constrained();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'analysis_due_on']);
            $table->index(['receiver_wallet_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pix_med_cases');
    }
};

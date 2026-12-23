<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TRANSACTION_TYPES = [
        'consortium_installment' => ['Parcela de consórcio', 'debit'],
        'consortium_bid' => ['Lance de consórcio retido', 'debit'],
        'consortium_bid_release' => ['Lance de consórcio devolvido', 'credit'],
        'consortium_bid_settlement' => ['Lance de consórcio vencedor', 'neutral'],
        'consortium_credit' => ['Carta de crédito do consórcio', 'credit'],
        'consortium_refund' => ['Restituição de consórcio', 'credit'],
        'consortium_reserve_share' => ['Rateio do fundo de reserva', 'credit'],
        'consortium_cover' => ['Cobertura do fundo comum', 'neutral'],
    ];

    public function up(): void
    {
        Schema::create('consortium_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60)->unique();
            $table->bigInteger('credit_cents');
            $table->unsignedSmallInteger('months');
            $table->unsignedSmallInteger('quota_count');
            $table->unsignedInteger('admin_fee_ppm');
            $table->unsignedInteger('reserve_ppm');
            $table->date('first_due_date');
            $table->unsignedSmallInteger('held_assemblies')->default(0);
            $table->date('closed_on')->nullable();
            $table->timestamps();
        });

        Schema::create('consortium_quotas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consortium_group_id')->constrained();
            $table->unsignedSmallInteger('number');
            $table->foreignId('wallet_id')->nullable()->index()->constrained();
            $table->date('joined_on')->nullable();
            $table->unsignedSmallInteger('contemplated_assembly')->nullable();
            $table->string('contemplation_form', 20)->nullable();
            $table->foreignId('credit_transaction_id')->nullable()->unique()->constrained('ledger_transactions');
            $table->bigInteger('refund_cents')->nullable();
            $table->bigInteger('reserve_share_cents')->nullable();
            $table->timestamps();

            $table->unique(['consortium_group_id', 'number']);
            $table->unique(['consortium_group_id', 'wallet_id']);
        });

        Schema::create('consortium_bids', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consortium_quota_id')->constrained();
            $table->foreignId('hold_transaction_id')->unique()->constrained('ledger_transactions');
            $table->unsignedSmallInteger('assembly_number');
            $table->unsignedSmallInteger('installment_count');
            $table->bigInteger('amount_cents');
            $table->string('status', 20);
            $table->timestamps();

            $table->index(['consortium_quota_id', 'status']);
        });

        Schema::create('consortium_installments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consortium_quota_id')->constrained();
            $table->unsignedSmallInteger('number');
            $table->date('due_date')->index();
            $table->bigInteger('fund_cents');
            $table->bigInteger('reserve_cents');
            $table->bigInteger('fee_cents');
            $table->foreignId('ledger_transaction_id')->nullable()->index()->constrained();
            $table->foreignId('consortium_bid_id')->nullable()->index()->constrained();
            $table->date('paid_on')->nullable();
            $table->timestamps();

            $table->unique(['consortium_quota_id', 'number']);
        });

        Schema::create('consortium_assemblies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consortium_group_id')->constrained();
            $table->unsignedSmallInteger('number');
            $table->date('held_on');
            $table->char('seed', 32);
            $table->json('draw_order');
            $table->json('disqualified');
            $table->unsignedSmallInteger('current_count');
            $table->unsignedSmallInteger('overdue_count');
            $table->unsignedSmallInteger('contemplated_count');
            $table->bigInteger('fund_before_cents');
            $table->bigInteger('reserve_before_cents');
            $table->bigInteger('fund_after_cents');
            $table->bigInteger('reserve_after_cents');
            $table->bigInteger('reserve_used_cents')->default(0);
            $table->bigInteger('advance_cents')->default(0);
            $table->timestamps();

            $table->unique(['consortium_group_id', 'number']);
        });

        foreach (self::TRANSACTION_TYPES as $code => [$label, $direction]) {
            DB::table('transaction_types')->insert(['code' => $code, 'label' => $label, 'direction' => $direction, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['consortium_assemblies', 'consortium_installments', 'consortium_bids', 'consortium_quotas', 'consortium_groups'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::table('transaction_types')->whereIn('code', array_keys(self::TRANSACTION_TYPES))->delete();
    }
};

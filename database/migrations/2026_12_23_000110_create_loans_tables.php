<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TRANSACTION_TYPES = [
        'loan_disbursement' => ['Empréstimo recebido', 'credit'],
        'loan_installment' => ['Parcela de empréstimo', 'debit'],
    ];

    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_id')->index()->constrained();
            $table->foreignId('ledger_transaction_id')->unique()->constrained();
            $table->string('system', 10);
            $table->bigInteger('principal_cents');
            $table->bigInteger('iof_daily_cents');
            $table->bigInteger('iof_additional_cents');
            $table->unsignedInteger('monthly_rate_ppm');
            $table->unsignedInteger('effective_cost_ppm');
            $table->unsignedInteger('late_fee_ppm');
            $table->unsignedInteger('late_interest_monthly_ppm');
            $table->date('contracted_on');
            $table->date('settled_on')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_installments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('loan_id')->constrained();
            $table->foreignId('ledger_transaction_id')->nullable()->unique()->constrained();
            $table->unsignedSmallInteger('number');
            $table->date('due_date');
            $table->string('status', 20)->default('open');
            $table->bigInteger('amortization_cents');
            $table->bigInteger('interest_cents');
            $table->bigInteger('late_fee_cents')->default(0);
            $table->bigInteger('late_interest_cents')->default(0);
            $table->date('late_since')->nullable();
            $table->bigInteger('paid_amortization_cents')->default(0);
            $table->bigInteger('paid_interest_cents')->default(0);
            $table->bigInteger('paid_charges_cents')->default(0);
            $table->date('paid_on')->nullable();
            $table->timestamps();

            $table->unique(['loan_id', 'number']);
            $table->index(['status', 'due_date']);
        });

        foreach (self::TRANSACTION_TYPES as $code => [$label, $direction]) {
            DB::table('transaction_types')->insert(['code' => $code, 'label' => $label, 'direction' => $direction, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_installments');
        Schema::dropIfExists('loans');
        DB::table('transaction_types')->whereIn('code', array_keys(self::TRANSACTION_TYPES))->delete();
    }
};

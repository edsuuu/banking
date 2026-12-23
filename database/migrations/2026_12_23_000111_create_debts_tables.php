<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TRANSACTION_TYPES = [
        'agreement_acceptance' => ['Acordo de dívida', 'neutral'],
        'agreement_down_payment' => ['Entrada de acordo', 'debit'],
        'agreement_installment' => ['Parcela de acordo', 'debit'],
        'agreement_break' => ['Quebra de acordo', 'neutral'],
    ];

    public function up(): void
    {
        Schema::create('debt_agreements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('loan_id')->index()->constrained();
            $table->foreignId('ledger_transaction_id')->nullable()->unique()->constrained();
            $table->string('status', 20)->index();
            $table->bigInteger('amortization_cents');
            $table->bigInteger('interest_cents');
            $table->bigInteger('charges_cents');
            $table->bigInteger('discount_cents');
            $table->bigInteger('down_payment_cents');
            $table->unsignedSmallInteger('installment_count');
            $table->unsignedInteger('monthly_rate_ppm');
            $table->unsignedInteger('effective_cost_ppm')->nullable();
            $table->unsignedSmallInteger('tolerance_days');
            $table->date('proposed_on');
            $table->date('valid_until');
            $table->date('closed_on')->nullable();
            $table->string('break_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('debt_agreement_loan_installment', function (Blueprint $table): void {
            $table->foreignId('debt_agreement_id')->constrained();
            $table->foreignId('loan_installment_id')->index()->constrained();

            $table->primary(['debt_agreement_id', 'loan_installment_id']);
        });

        Schema::create('debt_agreement_installments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('debt_agreement_id')->constrained();
            $table->foreignId('ledger_transaction_id')->nullable()->unique()->constrained();
            $table->unsignedSmallInteger('number');
            $table->date('due_date');
            $table->bigInteger('principal_cents');
            $table->bigInteger('interest_cents');
            $table->date('paid_on')->nullable();
            $table->timestamps();

            $table->unique(['debt_agreement_id', 'number']);
            $table->index(['paid_on', 'due_date']);
        });

        foreach (self::TRANSACTION_TYPES as $code => [$label, $direction]) {
            DB::table('transaction_types')->insert(['code' => $code, 'label' => $label, 'direction' => $direction, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_agreement_installments');
        Schema::dropIfExists('debt_agreement_loan_installment');
        Schema::dropIfExists('debt_agreements');
        DB::table('transaction_types')->whereIn('code', array_keys(self::TRANSACTION_TYPES))->delete();
    }
};

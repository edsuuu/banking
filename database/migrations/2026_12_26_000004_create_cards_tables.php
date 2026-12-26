<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string RETURNED_CHECK = 'check (returned_cents between 0 and amount_cents)';

    private const string MESSAGE = 'card_invoice_items so aceita acrescimo';

    private const array TRANSACTION_TYPES = [
        'card_purchase' => ['Compra no cartão', 'debit'],
        'card_refund' => ['Estorno de compra no cartão', 'credit'],
        'card_invoice_payment' => ['Pagamento de fatura do cartão', 'debit'],
        'card_credit_cashout' => ['Crédito do cartão recebido na conta', 'credit'],
    ];

    // O cartão guarda só os 4 dígitos finais: não há coluna para o número inteiro nem para o CVV, porque nenhum dos dois é gerado.
    public function up(): void
    {
        $isMysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_id')->unique()->constrained();
            $table->char('last4', 4);
            $table->string('status', 20);
            $table->bigInteger('limit_cents');
            $table->bigInteger('used_cents')->default(0);
            $table->unsignedTinyInteger('closing_day');
            $table->timestamps();
        });

        Schema::create('card_purchases', function (Blueprint $table) use ($isMysql): void {
            $table->id();
            $table->foreignId('card_id')->constrained();
            $table->string('request_key', 100);
            $table->string('merchant_name', 60);
            $table->bigInteger('amount_cents');
            $table->unsignedTinyInteger('installments');
            $table->string('status', 20);
            $table->string('decline_reason', 30)->nullable();
            $table->rawColumn('returned_cents', $isMysql ? 'bigint default 0' : 'bigint default 0 '.self::RETURNED_CHECK);
            $table->date('authorized_on');
            $table->date('captured_on')->nullable();
            $table->foreignId('capture_transaction_id')->nullable()->unique()->constrained('ledger_transactions');
            $table->timestamps();
            $table->unique(['card_id', 'request_key']);
            $table->index(['status', 'authorized_on']);
        });

        if ($isMysql) {
            DB::statement('alter table card_purchases add constraint card_purchases_returned_check '.self::RETURNED_CHECK);
        }

        Schema::create('card_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('card_id')->constrained();
            $table->unsignedInteger('number');
            $table->date('closes_on');
            $table->date('due_on');
            $table->string('status', 20);
            $table->foreignId('paid_transaction_id')->nullable()->unique()->constrained('ledger_transactions');
            $table->timestamps();
            $table->unique(['card_id', 'number']);
            $table->index(['status', 'closes_on']);
        });

        Schema::create('card_invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('card_invoice_id')->constrained();
            $table->foreignId('card_purchase_id')->nullable()->constrained();
            $table->unsignedTinyInteger('installment_number')->nullable();
            $table->string('kind', 20);
            $table->bigInteger('amount_cents');
            $table->string('description', 160);
            $table->foreignId('ledger_transaction_id')->nullable()->constrained();
            $table->date('posted_on');
        });

        Schema::create('card_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('card_purchase_id')->constrained();
            $table->bigInteger('amount_cents');
            $table->foreignId('ledger_transaction_id')->unique()->constrained();
            $table->timestamps();
        });

        $this->refuseChanges();

        foreach (self::TRANSACTION_TYPES as $code => [$label, $direction]) {
            DB::table('transaction_types')->insert(['code' => $code, 'label' => $label, 'direction' => $direction, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('card_refunds');
        Schema::dropIfExists('card_invoice_items');
        Schema::dropIfExists('card_invoices');
        Schema::dropIfExists('card_purchases');
        Schema::dropIfExists('cards');
        DB::table('transaction_types')->whereIn('code', array_keys(self::TRANSACTION_TYPES))->delete();
    }

    private function refuseChanges(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // A função nasceu com o livro-caixa e já diz o nome da tabela.
            DB::statement('CREATE TRIGGER card_invoice_items_append_only BEFORE UPDATE OR DELETE ON card_invoice_items FOR EACH ROW EXECUTE FUNCTION ledger_append_only()');

            return;
        }

        foreach (['update', 'delete'] as $operation) {
            $body = DB::getDriverName() === 'sqlite'
                ? "BEGIN SELECT RAISE(ABORT, '".self::MESSAGE."'); END"
                : "FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '".self::MESSAGE."'";

            DB::unprepared("CREATE TRIGGER card_invoice_items_no_{$operation} BEFORE {$operation} ON card_invoice_items {$body}");
        }
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string MESSAGE = 'audit_events so aceita acrescimo';

    // Sem chave estrangeira: a trilha tem de continuar inteira mesmo que o usuário ou a conta sumam.
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->string('occurred_at', 32);
            $table->string('actor_type', 10);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_role', 20)->nullable();
            $table->string('event', 60)->index();
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('wallet_id')->nullable()->index();
            $table->string('reason', 500)->nullable();
            // Texto, e não JSON: o PostgreSQL reordena as chaves do JSONB e o hash recalculado não bateria.
            $table->text('before');
            $table->text('after');
            $table->string('ip', 45)->nullable();
            $table->string('request_id', 40)->nullable();
            $table->char('previous_hash', 64)->unique();
            $table->char('hash', 64)->unique();
        });

        Schema::create('audit_head', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('last_event_id')->nullable();
            $table->char('last_hash', 64);
        });

        DB::table('audit_head')->insert(['last_hash' => str_repeat('0', 64)]);

        $this->refuseChanges();
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_head');
        Schema::dropIfExists('audit_events');
    }

    private function refuseChanges(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // A função nasceu com o livro-caixa e já diz o nome da tabela.
            DB::statement('CREATE TRIGGER audit_events_append_only BEFORE UPDATE OR DELETE ON audit_events FOR EACH ROW EXECUTE FUNCTION ledger_append_only()');

            return;
        }

        foreach (['update', 'delete'] as $operation) {
            $body = DB::getDriverName() === 'sqlite'
                ? "BEGIN SELECT RAISE(ABORT, '".self::MESSAGE."'); END"
                : "FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '".self::MESSAGE."'";

            DB::unprepared("CREATE TRIGGER audit_events_no_{$operation} BEFORE {$operation} ON audit_events {$body}");
        }
    }
};

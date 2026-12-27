<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string PENDING_CHECK = 'check (pending_cents >= 0)';

    // O Blueprint não cria CHECK, e o SQLite não aceita acrescentar depois.
    public function up(): void
    {
        $isMysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('account_blocks', function (Blueprint $table) use ($isMysql): void {
            $table->id();
            $table->foreignId('wallet_id')->constrained();
            $table->string('type', 20);
            $table->string('status', 20);
            $table->string('reason_code', 40);
            $table->string('internal_note', 500);
            $table->bigInteger('amount_cents')->nullable();
            $table->rawColumn('pending_cents', $isMysql ? 'bigint default 0' : 'bigint default 0 '.self::PENDING_CHECK);
            $table->string('origin_type', 40)->nullable();
            $table->unsignedBigInteger('origin_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('released_by')->nullable()->constrained('users');
            $table->timestamp('released_at')->nullable();
            $table->string('release_note', 500)->nullable();
            $table->timestamps();
            $table->index(['wallet_id', 'status']);
        });

        if ($isMysql) {
            DB::statement('alter table account_blocks add constraint account_blocks_pending_check '.self::PENDING_CHECK);
        }

        Schema::create('account_block_holds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_block_id')->constrained();
            $table->foreignId('wallet_hold_id')->unique()->constrained();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_block_holds');
        Schema::dropIfExists('account_blocks');
    }
};

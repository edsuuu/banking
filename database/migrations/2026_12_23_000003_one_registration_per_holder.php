<?php

declare(strict_types=1);

use App\Domain\Accounts\HolderFormat;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Confere tudo antes de escrever: nem todo banco desfaz mudança de esquema.
     *
     * @throws RuntimeException
     */
    public function up(): void
    {
        $documents = $this->formatted('users', 'document', HolderFormat::document(...));
        $phones = $this->formatted('users', 'phone', HolderFormat::phone(...));
        $taxIds = $this->formatted('businesses', 'tax_id', HolderFormat::document(...));

        $this->store('users', 'document', $documents);
        $this->store('users', 'phone', $phones);
        $this->store('businesses', 'tax_id', $taxIds);

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('document');
            $table->unique('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['document']);
            $table->dropUnique(['phone']);
        });
    }

    /**
     * Qual dos cadastros repetidos fica é decisão de gente: os dois podem ter conta e dinheiro.
     *
     * @param  Closure(string): string  $format
     * @return array<int, string>
     *
     * @throws RuntimeException
     */
    private function formatted(string $table, string $column, Closure $format): array
    {
        $values = DB::table($table)->whereNotNull($column)->orderBy('id')->pluck($column, 'id')->map($format)->all();
        $repeated = array_filter(array_count_values(array_filter($values)), fn (int $times): bool => $times > 1);

        if (! empty($repeated)) {
            $ids = implode(', ', array_keys(array_filter($values, fn (string $value): bool => isset($repeated[$value]))));

            throw new RuntimeException("Há cadastros repetidos em {$table}.{$column}, nos ids {$ids}. Deixe um só por titular e rode de novo. Nada foi alterado.");
        }

        return $values;
    }

    /**
     * @param  array<int, string>  $values
     */
    private function store(string $table, string $column, array $values): void
    {
        foreach ($values as $id => $value) {
            DB::table($table)->where('id', $id)->update([$column => $value === '' ? null : $value]);
        }
    }
};

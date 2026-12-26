<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait WithDatabaseSnapshot
{
    /**
     * Todas as linhas de todas as tabelas. Comparar dois retratos acha qualquer coisa que tenha ficado pela metade.
     *
     * @param  list<string>|null  $tables  nulo para todas
     * @return array<string, list<string>>
     */
    protected function snapshot(?array $tables = null): array
    {
        $snapshot = [];

        foreach ($tables ?? Schema::getTableListing(schemaQualified: false) as $table) {
            $rows = DB::table($table)->get()->map(fn (object $row): string => serialize((array) $row))->all();
            sort($rows);
            $snapshot[$table] = $rows;
        }

        ksort($snapshot);

        return $snapshot;
    }
}

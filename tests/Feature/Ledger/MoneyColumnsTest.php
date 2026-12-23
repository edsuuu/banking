<?php

declare(strict_types=1);

namespace Tests\Feature\Ledger;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class MoneyColumnsTest extends TestCase
{
    use RefreshDatabase;

    private const array LEGACY_DECIMALS = [
        'plans.price',
        'products.price',
        'wallet_holds.amount',
        'wallet_transactions.amount',
        'wallet_transactions.balance_after',
        'wallets.available_balance',
        'wallets.pending_balance',
        'withdrawal_requests.amount',
    ];

    public function test_no_new_column_keeps_money_outside_integer_cents(): void
    {
        $decimals = [];

        foreach (Schema::getTables() as $table) {
            foreach (Schema::getColumns($table['name']) as $column) {
                if (in_array($column['type_name'], ['numeric', 'decimal', 'float', 'double', 'real', 'float4', 'float8'], true)) {
                    $decimals[] = "{$table['name']}.{$column['name']}";
                }
            }
        }

        sort($decimals);

        $this->assertSame(self::LEGACY_DECIMALS, $decimals);
    }
}

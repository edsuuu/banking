<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Ledger;

use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Tests\Corrida\Scenario;

/**
 * Contraprova: lê o saldo, decide no PHP e grava. É o jeito que perde dinheiro.
 */
final class NaiveTransfer implements Scenario
{
    /**
     * @param  array{cents: int, from: string, to: string}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $from = LedgerAccount::query()->where('code', $arguments['from'])->sole();
        $to = LedgerAccount::query()->where('code', $arguments['to'])->sole();

        if ($from->balance_cents < $arguments['cents']) {
            return ['outcome' => 'sem saldo'];
        }

        usleep(500_000);

        $transaction = LedgerTransaction::query()->create([
            'idempotency_key' => "ingenua-{$index}",
            'kind' => 'transfer_out',
            'fingerprint' => str_repeat('0', 64),
            'business_date' => now()->toDateString(),
        ]);

        foreach ([[$from, -$arguments['cents']], [$to, $arguments['cents']]] as [$account, $cents]) {
            $balance = $account->balance_cents + $cents;

            LedgerAccount::query()->whereKey($account->id)->update(['balance_cents' => $balance]);
            LedgerEntry::query()->create([
                'ledger_transaction_id' => $transaction->id,
                'ledger_account_id' => $account->id,
                'amount_cents' => $cents,
                'balance_after_cents' => $balance,
                'memo' => 'Contraprova',
            ]);
        }

        return ['outcome' => 'feita'];
    }
}

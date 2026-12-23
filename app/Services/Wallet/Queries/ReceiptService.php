<?php

declare(strict_types=1);

namespace App\Services\Wallet\Queries;

use App\Domain\Ledger\AccountKind;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Builder;

final class ReceiptService
{
    /**
     * Nulo quando o lançamento não mexeu no saldo desta conta: quem não é parte não sabe nem que ele existe.
     */
    public function find(Wallet $wallet, int $transactionId): ?LedgerEntry
    {
        return LedgerEntry::query()
            ->with(['transaction.type', 'transaction.reverses', 'transaction.entries.account.wallet.business'])
            ->where('ledger_transaction_id', $transactionId)
            ->whereHas('account', fn (Builder $account): Builder => $account->where('code', "customer:{$wallet->id}"))
            ->first();
    }

    /**
     * De onde o dinheiro saiu e para onde foi, sem o saldo de ninguém.
     *
     * @return array{from: list<array{name: string, detail: string, cents: int}>, to: list<array{name: string, detail: string, cents: int}>}
     */
    public function parties(LedgerTransaction $transaction): array
    {
        $parties = ['from' => [], 'to' => []];

        foreach ($transaction->entries as $entry) {
            $parties[$entry->isCredit() ? 'to' : 'from'][] = $this->party($entry);
        }

        return $parties;
    }

    /**
     * @return array{name: string, detail: string, cents: int}
     */
    private function party(LedgerEntry $entry): array
    {
        $wallet = $entry->account->wallet;
        $kind = $entry->account->kind;

        if (is_null($wallet)) {
            return ['name' => $kind->label(), 'detail' => '', 'cents' => abs($entry->amount_cents)];
        }

        $account = "Agência {$wallet->branch}, conta {$wallet->number}";

        return [
            'name' => $wallet->business->holderName(),
            'detail' => $kind === AccountKind::Customer ? $account : "{$account} · {$kind->label()}",
            'cents' => abs($entry->amount_cents),
        ];
    }
}

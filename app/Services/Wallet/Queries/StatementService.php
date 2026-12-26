<?php

declare(strict_types=1);

namespace App\Services\Wallet\Queries;

use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\TransactionType;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Builder;

final class StatementService
{
    /**
     * Da mais nova para a mais antiga. O saldo de cada linha é refeito na ordem das datas: a rotina de um dia
     * atrasado lança depois com data anterior, e o saldo guardado na partida segue a ordem de gravação.
     * Sentido e tipo só escolhem linhas; o saldo continua contando as que ficaram de fora.
     *
     * @return Builder<LedgerEntry>
     */
    public function lines(Wallet $wallet, StatementFilter $filter): Builder
    {
        $period = $this->entries($wallet)
            ->whereDate('ledger_transactions.business_date', '>=', $filter->start)
            ->whereDate('ledger_transactions.business_date', '<=', $filter->end)
            ->select(['ledger_entries.id', 'ledger_transaction_id', 'ledger_account_id', 'amount_cents', 'memo', 'business_date', 'ledger_transactions.kind'])
            ->selectRaw('? + SUM(amount_cents) OVER (ORDER BY business_date, ledger_entries.id) AS balance_after_cents', [$this->summary($wallet, $filter)['opening']]);

        return LedgerEntry::query()
            ->fromSub($period, 'ledger_entries')
            ->with('transaction.type')
            ->when($filter->direction, fn (Builder $query): Builder => $query->where('amount_cents', $filter->direction === 'credit' ? '>' : '<', 0))
            ->when($filter->kind, fn (Builder $query): Builder => $query->where('kind', $filter->kind))
            ->orderByDesc('business_date')
            ->orderByDesc('id');
    }

    /**
     * Sempre do período inteiro: com sentido ou tipo escolhido, a conta não fecharia.
     *
     * @return array{opening: int, credits: int, debits: int, closing: int}
     */
    public function summary(Wallet $wallet, StatementFilter $filter): array
    {
        $until = $this->entries($wallet)->whereDate('ledger_transactions.business_date', '<=', $filter->end);
        $inside = (clone $until)->whereDate('ledger_transactions.business_date', '>=', $filter->start);

        $closing = (int) $until->sum('amount_cents');
        $credits = (int) (clone $inside)->where('amount_cents', '>', 0)->sum('amount_cents');
        $debits = abs((int) $inside->where('amount_cents', '<', 0)->sum('amount_cents'));

        return ['opening' => $closing - $credits + $debits, 'credits' => $credits, 'debits' => $debits, 'closing' => $closing];
    }

    /**
     * @return array<string, string>
     */
    public function kinds(Wallet $wallet): array
    {
        return TransactionType::query()
            ->whereIn('code', $this->entries($wallet)->select('ledger_transactions.kind'))
            ->orderBy('label')
            ->pluck('label', 'code')
            ->all();
    }

    /**
     * @return Builder<LedgerEntry>
     */
    private function entries(Wallet $wallet): Builder
    {
        return LedgerEntry::query()
            ->join('ledger_transactions', 'ledger_transactions.id', '=', 'ledger_entries.ledger_transaction_id')
            ->whereIn('ledger_account_id', LedgerAccount::query()->where('code', "customer:{$wallet->id}")->select('id'));
    }
}

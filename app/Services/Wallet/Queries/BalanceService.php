<?php

declare(strict_types=1);

namespace App\Services\Wallet\Queries;

use App\Domain\Ledger\AccountKind;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Services\Wallet\Contracts\BalanceServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class BalanceService implements BalanceServiceInterface
{
    public function getAvailableBalance(Wallet $wallet): int
    {
        return $this->balance($wallet, AccountKind::Customer);
    }

    public function getPendingBalance(Wallet $wallet): int
    {
        return $this->balance($wallet, AccountKind::Pending);
    }

    public function getHeldBalance(Wallet $wallet): int
    {
        return $this->balance($wallet, AccountKind::Held);
    }

    public function getTotalBalance(Wallet $wallet): int
    {
        return (int) LedgerAccount::query()->where('wallet_id', $wallet->id)->sum('balance_cents');
    }

    /**
     * @param  array{direction?: string, type_code?: string, start_date?: string, end_date?: string}  $filters
     * @return LengthAwarePaginator<int, LedgerEntry>
     */
    public function getTransactionHistory(Wallet $wallet, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = LedgerEntry::query()
            ->with('transaction')
            ->whereHas('account', fn (Builder $account): Builder => $account->where('code', "customer:{$wallet->id}"))
            ->orderByDesc('id');

        if (isset($filters['direction'])) {
            $query->where('amount_cents', $filters['direction'] === 'credit' ? '>' : '<', 0);
        }

        if (isset($filters['type_code'])) {
            $query->whereHas('transaction', fn (Builder $transaction): Builder => $transaction->where('kind', $filters['type_code']));
        }

        if (isset($filters['start_date'])) {
            $query->whereHas('transaction', fn (Builder $transaction): Builder => $transaction->where('business_date', '>=', $filters['start_date']));
        }

        if (isset($filters['end_date'])) {
            $query->whereHas('transaction', fn (Builder $transaction): Builder => $transaction->where('business_date', '<=', $filters['end_date']));
        }

        return $query->paginate($perPage);
    }

    /**
     * Pedido sem lançamento é da carteira antiga e não mexe neste saldo.
     *
     * @return LengthAwarePaginator<int, WithdrawalRequest>
     */
    public function getWithdrawalHistory(Wallet $wallet, int $perPage = 10): LengthAwarePaginator
    {
        return $wallet->withdrawalRequests()
            ->whereNotNull('ledger_transaction_id')
            ->with(['withdrawalMethod', 'transactionStatus'])
            ->latest('id')
            ->paginate($perPage, pageName: 'saques');
    }

    private function balance(Wallet $wallet, AccountKind $kind): int
    {
        return (int) LedgerAccount::query()->where('code', "{$kind->value}:{$wallet->id}")->value('balance_cents');
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Wallet\Contracts;

use App\Models\LedgerEntry;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use Illuminate\Pagination\LengthAwarePaginator;

interface BalanceServiceInterface
{
    public function getAvailableBalance(Wallet $wallet): int;

    public function getPendingBalance(Wallet $wallet): int;

    public function getHeldBalance(Wallet $wallet): int;

    public function getTotalBalance(Wallet $wallet): int;

    /**
     * @param  array{direction?: string, type_code?: string, start_date?: string, end_date?: string}  $filters
     * @return LengthAwarePaginator<int, LedgerEntry>
     */
    public function getTransactionHistory(Wallet $wallet, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * @return LengthAwarePaginator<int, WithdrawalRequest>
     */
    public function getWithdrawalHistory(Wallet $wallet, int $perPage = 10): LengthAwarePaginator;
}

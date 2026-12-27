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

    /**
     * @return array{withdrawals: int, bids: int, blocks: int, reviews: int, others: int}
     */
    public function getHeldByReason(?Wallet $wallet = null): array;

    public function getTotalBalance(Wallet $wallet): int;

    /**
     * @return LengthAwarePaginator<int, LedgerEntry>
     */
    public function getTransactionHistory(Wallet $wallet, int $perPage = 15): LengthAwarePaginator;

    /**
     * @return LengthAwarePaginator<int, WithdrawalRequest>
     */
    public function getWithdrawalHistory(Wallet $wallet, int $perPage = 10): LengthAwarePaginator;
}

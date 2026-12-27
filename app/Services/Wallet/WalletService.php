<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Models\BankAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Models\WalletHold;
use App\Models\WithdrawalRequest;
use App\Services\Bank\RecentConfirmation;
use App\Services\Wallet\Contracts\BalanceServiceInterface;
use App\Services\Wallet\Contracts\DepositServiceInterface;
use App\Services\Wallet\Contracts\HoldServiceInterface;
use App\Services\Wallet\Contracts\TransferServiceInterface;
use App\Services\Wallet\Contracts\WithdrawalServiceInterface;
use App\Services\Wallet\Operations\RefundService;
use DateTimeInterface;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class WalletService
{
    public function __construct(
        private DepositServiceInterface $depositService,
        private WithdrawalServiceInterface $withdrawalService,
        private TransferServiceInterface $transferService,
        private HoldServiceInterface $holdService,
        private BalanceServiceInterface $balanceService,
        private RefundService $refundService,
    ) {}

    public function getAvailableBalance(Wallet $wallet): int
    {
        return $this->balanceService->getAvailableBalance($wallet);
    }

    public function getPendingBalance(Wallet $wallet): int
    {
        return $this->balanceService->getPendingBalance($wallet);
    }

    public function getHeldBalance(Wallet $wallet): int
    {
        return $this->balanceService->getHeldBalance($wallet);
    }

    /**
     * Sem carteira, é a soma do banco inteiro.
     *
     * @return array{withdrawals: int, bids: int, blocks: int, reviews: int, others: int}
     */
    public function getHeldByReason(?Wallet $wallet = null): array
    {
        return $this->balanceService->getHeldByReason($wallet);
    }

    public function getTotalBalance(Wallet $wallet): int
    {
        return $this->balanceService->getTotalBalance($wallet);
    }

    public function deposit(Wallet $wallet, int $cents, string $key, string $description = 'Depósito'): LedgerTransaction
    {
        return $this->depositService->deposit($wallet, $cents, $key, $description);
    }

    public function addPendingBalance(Wallet $wallet, int $cents, string $key, string $description = 'Depósito a liberar'): LedgerTransaction
    {
        return $this->depositService->addPendingBalance($wallet, $cents, $key, $description);
    }

    public function releasePendingBalance(Wallet $wallet, int $cents, string $key): LedgerTransaction
    {
        return $this->depositService->releasePendingBalance($wallet, $cents, $key);
    }

    public function transfer(Wallet $from, Wallet $to, int $cents, string $key, RecentConfirmation $confirmation): LedgerTransaction
    {
        return $this->transferService->transfer($from, $to, $cents, $key, $confirmation);
    }

    public function requestWithdrawal(
        Wallet $wallet,
        int $cents,
        int $withdrawalMethodId,
        BankAccount $bankAccount,
        string $key,
        RecentConfirmation $confirmation
    ): WithdrawalRequest {
        return $this->withdrawalService->requestWithdrawal($wallet, $cents, $withdrawalMethodId, $bankAccount, $key, $confirmation);
    }

    public function processWithdrawal(WithdrawalRequest $withdrawal): LedgerTransaction
    {
        return $this->withdrawalService->processWithdrawal($withdrawal);
    }

    public function cancelWithdrawal(WithdrawalRequest $withdrawal, string $reason): void
    {
        $this->withdrawalService->cancelWithdrawal($withdrawal, $reason);
    }

    public function rejectWithdrawal(WithdrawalRequest $withdrawal, string $reason): void
    {
        $this->withdrawalService->rejectWithdrawal($withdrawal, $reason);
    }

    public function createHold(Wallet $wallet, int $cents, string $reason, string $key, ?DateTimeInterface $expiresAt = null): WalletHold
    {
        return $this->holdService->createHold($wallet, $cents, $reason, $key, $expiresAt);
    }

    public function releaseHold(WalletHold $hold): void
    {
        $this->holdService->releaseHold($hold);
    }

    public function expireHolds(): int
    {
        return $this->holdService->expireHolds();
    }

    public function refund(LedgerTransaction $original, string $reason): LedgerTransaction
    {
        return $this->refundService->refund($original, $reason);
    }

    /**
     * @return LengthAwarePaginator<int, LedgerEntry>
     */
    public function getTransactionHistory(Wallet $wallet, int $perPage = 15): LengthAwarePaginator
    {
        return $this->balanceService->getTransactionHistory($wallet, $perPage);
    }

    /**
     * @return LengthAwarePaginator<int, WithdrawalRequest>
     */
    public function getWithdrawalHistory(Wallet $wallet, int $perPage = 10): LengthAwarePaginator
    {
        return $this->balanceService->getWithdrawalHistory($wallet, $perPage);
    }
}

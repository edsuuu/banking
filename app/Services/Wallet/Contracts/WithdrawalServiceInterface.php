<?php

declare(strict_types=1);

namespace App\Services\Wallet\Contracts;

use App\Models\BankAccount;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Services\Bank\RecentConfirmation;

interface WithdrawalServiceInterface
{
    public function requestWithdrawal(
        Wallet $wallet,
        int $cents,
        int $withdrawalMethodId,
        BankAccount $bankAccount,
        string $key,
        RecentConfirmation $confirmation
    ): WithdrawalRequest;

    public function processWithdrawal(WithdrawalRequest $withdrawal): LedgerTransaction;

    public function cancelWithdrawal(WithdrawalRequest $withdrawal, string $reason): void;

    public function rejectWithdrawal(WithdrawalRequest $withdrawal, string $reason): void;
}

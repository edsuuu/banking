<?php

declare(strict_types=1);

namespace App\Services\Wallet\Contracts;

use App\Models\LedgerTransaction;
use App\Models\Wallet;

interface DepositServiceInterface
{
    public function deposit(Wallet $wallet, int $cents, string $key, string $description = 'Depósito'): LedgerTransaction;

    public function addPendingBalance(Wallet $wallet, int $cents, string $key, string $description = 'Depósito a liberar'): LedgerTransaction;

    public function releasePendingBalance(Wallet $wallet, int $cents, string $key): LedgerTransaction;
}

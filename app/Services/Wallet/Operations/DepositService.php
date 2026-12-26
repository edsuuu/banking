<?php

declare(strict_types=1);

namespace App\Services\Wallet\Operations;

use App\Domain\Ledger\Posting;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Services\Ledger\LedgerService;
use App\Services\Wallet\Contracts\DepositServiceInterface;

final readonly class DepositService implements DepositServiceInterface
{
    public function __construct(private LedgerService $ledger) {}

    public function deposit(Wallet $wallet, int $cents, string $key, string $description = 'Depósito'): LedgerTransaction
    {
        return $this->ledger->post("deposit:{$wallet->id}:{$key}", 'deposit', (new Posting)
            ->debit('settlement', $cents, $description)
            ->credit("customer:{$wallet->id}", $cents, $description));
    }

    public function addPendingBalance(Wallet $wallet, int $cents, string $key, string $description = 'Depósito a liberar'): LedgerTransaction
    {
        return $this->ledger->post("pending-deposit:{$wallet->id}:{$key}", 'pending_deposit', (new Posting)
            ->debit('settlement', $cents, $description)
            ->credit("pending:{$wallet->id}", $cents, $description));
    }

    public function releasePendingBalance(Wallet $wallet, int $cents, string $key): LedgerTransaction
    {
        return $this->ledger->post("pending-release:{$wallet->id}:{$key}", 'pending_release', (new Posting)
            ->debit("pending:{$wallet->id}", $cents, 'Depósito liberado')
            ->credit("customer:{$wallet->id}", $cents, 'Depósito liberado'));
    }
}

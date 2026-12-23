<?php

declare(strict_types=1);

namespace App\Services\Wallet\Operations;

use App\Domain\Ledger\Posting;
use App\Exceptions\Wallet\WalletException;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Ledger\LedgerService;
use App\Services\Wallet\Contracts\TransferServiceInterface;

final readonly class TransferService implements TransferServiceInterface
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * @throws WalletException
     */
    public function transfer(Wallet $from, Wallet $to, int $cents, string $key, RecentConfirmation $confirmation): LedgerTransaction
    {
        if ($from->is($to)) {
            throw new WalletException('Essa é a sua própria conta. Informe a conta de outra pessoa.');
        }

        return $this->ledger->post("transfer:{$from->id}:{$key}", 'transfer', (new Posting)
            ->debit("customer:{$from->id}", $cents, "Transferência para {$to->business->holderName()}")
            ->credit("customer:{$to->id}", $cents, "Transferência de {$from->business->holderName()}"));
    }
}

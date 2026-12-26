<?php

declare(strict_types=1);

namespace App\Services\Wallet\Operations;

use App\Domain\Ledger\Posting;
use App\Exceptions\Wallet\WalletException;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Ledger\LedgerService;
use App\Services\Pix\PixLimitService;
use App\Services\Wallet\Contracts\TransferServiceInterface;
use Illuminate\Support\Facades\DB;

final readonly class TransferService implements TransferServiceInterface
{
    public function __construct(private LedgerService $ledger, private PixLimitService $pixLimits) {}

    /**
     * @throws WalletException
     */
    public function transfer(Wallet $from, Wallet $to, int $cents, string $key, RecentConfirmation $confirmation): LedgerTransaction
    {
        if ($from->is($to)) {
            throw new WalletException('Essa é a sua própria conta. Informe a conta de outra pessoa.');
        }

        return DB::transaction(function () use ($from, $to, $cents, $key): LedgerTransaction {
            $transaction = $this->ledger->post("transfer:{$from->id}:{$key}", 'transfer', (new Posting)
                ->debit("customer:{$from->id}", $cents, "Transferência para {$to->business->holderName()}")
                ->credit("customer:{$to->id}", $cents, "Transferência de {$from->business->holderName()}"));

            if ($transaction->wasRecentlyCreated) {
                $this->pixLimits->consumeTransfer($from, $to, $cents);
            }

            return $transaction;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }
}

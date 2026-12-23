<?php

declare(strict_types=1);

namespace App\Services\Wallet\Contracts;

use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;

interface TransferServiceInterface
{
    public function transfer(Wallet $from, Wallet $to, int $cents, string $key, RecentConfirmation $confirmation): LedgerTransaction;
}

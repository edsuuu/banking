<?php

declare(strict_types=1);

namespace App\Exceptions\Ledger;

use App\Exceptions\Wallet\WalletException;

final class IdempotencyConflictException extends WalletException
{
    public function __construct(public readonly string $idempotencyKey)
    {
        parent::__construct('Esta operação já foi feita com outros dados. Atualize a página e comece de novo.');
    }
}

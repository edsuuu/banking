<?php

declare(strict_types=1);

namespace App\Exceptions\Ledger;

use App\Exceptions\Wallet\WalletException;

final class AccountNotOpenException extends WalletException
{
    public function __construct(public readonly string $accountCode)
    {
        parent::__construct('A conta ainda não foi aberta.');
    }
}

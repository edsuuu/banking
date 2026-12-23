<?php

namespace App\Exceptions\Wallet;

class InsufficientBalanceException extends WalletException
{
    public function __construct(
        public readonly string $requested,
        public readonly string $available,
        string $message = 'Saldo insuficiente'
    ) {
        parent::__construct($message);
    }
}

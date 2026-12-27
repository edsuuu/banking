<?php

declare(strict_types=1);

namespace App\Exceptions\Blocks;

use App\Exceptions\Wallet\WalletException;

/**
 * Estende WalletException porque a rotina do dia a captura e segue: uma conta bloqueada não para o banco inteiro.
 */
final class AccountBlockedException extends WalletException
{
    public function __construct()
    {
        parent::__construct('Há um bloqueio na conta que não deixa fazer esta operação. Veja o aviso na tela da Conta.');
    }
}

<?php

declare(strict_types=1);

namespace App\Exceptions\Fraud;

use App\Exceptions\Wallet\WalletException;

/**
 * Nunca diz a regra: quem estivesse testando limites aprenderia com a resposta.
 */
final class OperationDeniedException extends WalletException
{
    public function __construct(bool $hasReturned = false)
    {
        parent::__construct('Não foi possível concluir esta operação.'.($hasReturned ? ' O valor que estava em conferência voltou para o seu saldo.' : ''));
    }
}

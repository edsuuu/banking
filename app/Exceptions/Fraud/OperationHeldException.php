<?php

declare(strict_types=1);

namespace App\Exceptions\Fraud;

use App\Exceptions\Wallet\WalletException;

/**
 * Não é falha: o valor já está separado e a análise gravada quando ela sobe.
 */
final class OperationHeldException extends WalletException
{
    public function __construct(public readonly string $answerBy)
    {
        parent::__construct("Seguramos esta operação para conferência. Você tem resposta até {$answerBy}. O valor está separado na sua conta e não some.");
    }
}

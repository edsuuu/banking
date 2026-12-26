<?php

declare(strict_types=1);

namespace App\Domain\Fraud;

/**
 * O que foi medido sobre uma operação antes de ela acontecer. Saída é transferência, Pix enviado ou compra no cartão.
 */
final readonly class FraudSignals
{
    /**
     * @param  int  $habitCount  saídas no período da média, sem a atual
     * @param  int  $habitCents  soma delas
     * @param  int  $recentOutflows  saídas nos últimos minutos, com a atual e com as que ficaram em conferência
     */
    public function __construct(
        public int $amountCents,
        public int $habitCount = 0,
        public int $habitCents = 0,
        public int $recentOutflows = 1,
        public bool $isNewDestination = false,
        public bool $isNight = false,
        public bool $hasRecentCredentialChange = false,
        public bool $isFlaggedDestination = false,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Fraud;

/**
 * O valor é o tipo do lançamento que a operação faz.
 */
enum FraudOperation: string
{
    case Transfer = 'transfer';
    case Pix = 'pix';
    case CardPurchase = 'card_purchase';

    public function label(): string
    {
        return match ($this) {
            self::Transfer => 'Transferência',
            self::Pix => 'Pix',
            self::CardPurchase => 'Compra no cartão',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Cards;

enum DeclineReason: string
{
    case AccountBlocked = 'account_blocked';
    case CardBlocked = 'card_blocked';
    case OverdueInvoice = 'overdue_invoice';
    case Limit = 'limit';

    public function label(): string
    {
        return match ($this) {
            self::AccountBlocked => 'Conta bloqueada',
            self::CardBlocked => 'Cartão bloqueado',
            self::OverdueInvoice => 'Fatura vencida',
            self::Limit => 'Limite insuficiente',
        };
    }
}

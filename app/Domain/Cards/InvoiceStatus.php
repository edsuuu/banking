<?php

declare(strict_types=1);

namespace App\Domain\Cards;

enum InvoiceStatus: string
{
    case Scheduled = 'scheduled';
    case Open = 'open';
    case Closed = 'closed';
    case Paid = 'paid';
    case Overdue = 'overdue';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Futura',
            self::Open => 'Aberta',
            self::Closed => 'Fechada',
            self::Paid => 'Paga',
            self::Overdue => 'Vencida',
        };
    }

    /**
     * Fatura fechada não ganha linha de compra nem de estorno: o que já foi cobrado não muda.
     */
    public function takesItems(): bool
    {
        return in_array($this, [self::Scheduled, self::Open], true);
    }

    public function isPayable(): bool
    {
        return in_array($this, [self::Closed, self::Overdue], true);
    }
}

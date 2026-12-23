<?php

declare(strict_types=1);

namespace App\Domain\Loans;

enum InstallmentStatus: string
{
    case Open = 'open';
    case Overdue = 'overdue';
    case Paid = 'paid';
    case Renegotiated = 'renegotiated';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'A vencer',
            self::Overdue => 'Atrasada',
            self::Paid => 'Paga',
            self::Renegotiated => 'Em acordo',
        };
    }
}

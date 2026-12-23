<?php

declare(strict_types=1);

namespace App\Domain\Consortium;

enum BidStatus: string
{
    case Held = 'held';
    case Won = 'won';
    case Lost = 'lost';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Held => 'Retido',
            self::Won => 'Venceu',
            self::Lost => 'Devolvido',
            self::Cancelled => 'Cancelado',
        };
    }
}

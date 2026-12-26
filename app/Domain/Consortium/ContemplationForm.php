<?php

declare(strict_types=1);

namespace App\Domain\Consortium;

enum ContemplationForm: string
{
    case Draw = 'draw';
    case Bid = 'bid';
    case Additional = 'additional';

    public function label(): string
    {
        return match ($this) {
            self::Draw => 'Sorteio',
            self::Bid => 'Lance',
            self::Additional => 'Sorteio adicional',
        };
    }
}

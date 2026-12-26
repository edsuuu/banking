<?php

declare(strict_types=1);

namespace App\Domain\Debts;

enum AgreementStatus: string
{
    case Proposed = 'proposed';
    case Active = 'active';
    case Fulfilled = 'fulfilled';
    case Broken = 'broken';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => 'Proposta',
            self::Active => 'Em dia',
            self::Fulfilled => 'Cumprido',
            self::Broken => 'Quebrado',
        };
    }
}

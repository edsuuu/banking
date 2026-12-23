<?php

declare(strict_types=1);

namespace App\Domain\Loans;

enum AmortizationSystem: string
{
    case Price = 'price';
    case Sac = 'sac';

    public function label(): string
    {
        return match ($this) {
            self::Price => 'Tabela Price',
            self::Sac => 'SAC',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Access;

enum UserRole: string
{
    case Customer = 'customer';
    case Operator = 'operator';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Cliente',
            self::Operator => 'Operador',
        };
    }
}

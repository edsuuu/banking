<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

enum BlockStatus: string
{
    case Active = 'active';
    case Released = 'released';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Ativo',
            self::Released => 'Encerrado',
        };
    }
}

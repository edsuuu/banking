<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

enum BlockType: string
{
    case Total = 'total';
    case Outbound = 'outbound';
    case Amount = 'amount';

    public function label(): string
    {
        return match ($this) {
            self::Total => 'Bloqueio total',
            self::Outbound => 'Bloqueio de saída',
            self::Amount => 'Bloqueio de valor',
        };
    }

    /**
     * Para o operador escolher.
     */
    public function description(): string
    {
        return match ($this) {
            self::Total => 'Nada sai, nem parcela de dívida: ela atrasa e os encargos correm. O que entra fica parado.',
            self::Outbound => 'Transferência, Pix, saque, lance e empréstimo novo param. Dívida continua sendo paga.',
            self::Amount => 'Separa um valor. O resto do saldo continua livre depois que o valor estiver completo.',
        };
    }
}

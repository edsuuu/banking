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
            self::Outbound => 'Transferência, Pix, saque, lance, compra no cartão e empréstimo novo param. Dívida continua sendo paga.',
            self::Amount => 'Separa um valor. O resto do saldo continua livre depois que o valor estiver completo.',
        };
    }

    /**
     * Para a pessoa bloqueada: o que parou.
     */
    public function stops(): string
    {
        return match ($this) {
            self::Total => 'Nada sai da conta: nem transferência, Pix, saque, lance, compra no cartão ou empréstimo novo, nem pagamento de dívida. Parcela que vencer atrasa e os encargos correm. Fatura que vencer fica vencida.',
            self::Outbound => 'Transferência, Pix, saque, lance de consórcio, compra no cartão e empréstimo novo.',
            self::Amount => 'Só o valor separado.',
        };
    }

    /**
     * Para a pessoa bloqueada: o que ela ainda faz.
     */
    public function keeps(): string
    {
        return match ($this) {
            self::Total => 'Você recebe normalmente, vê o extrato e pode devolver um Pix recebido.',
            self::Outbound => 'Você recebe normalmente, paga a fatura do cartão e parcela de empréstimo, acordo e consórcio, e pode devolver um Pix recebido.',
            self::Amount => 'Você usa o resto do saldo como sempre.',
        };
    }
}

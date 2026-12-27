<?php

declare(strict_types=1);

namespace App\Domain\Cards;

enum DisputeStatus: string
{
    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';
    case WonByTimeout = 'won_by_timeout';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Em análise',
            self::Won => 'Aceita, crédito definitivo',
            self::Lost => 'Não aceita, crédito desfeito',
            self::WonByTimeout => 'Aceita por falta de resposta',
        };
    }

    /**
     * O que o cliente lê sobre o resultado.
     */
    public function explanation(): string
    {
        return match ($this) {
            self::Open => 'O valor está na fatura aberta, como crédito provisório. Ele só libera limite, e só vai para a conta, se a decisão for a seu favor. Se for contra, é cobrado de novo.',
            self::Won => 'O banco decidiu a seu favor. O crédito que já estava na fatura agora é definitivo, e o limite foi liberado.',
            self::Lost => 'O banco decidiu contra você. O crédito provisório foi desfeito e o valor voltou na fatura aberta.',
            self::WonByTimeout => 'O banco não respondeu no prazo, e por isso a decisão é a seu favor. O crédito que já estava na fatura agora é definitivo, e o limite foi liberado.',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Pix;

enum MedStatus: string
{
    case Analysing = 'analysing';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';
    case NoBalance = 'no_balance';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    /** O banco concluiu que foi golpe, com ou sem dinheiro para devolver. */
    public const array ACCEPTED = [self::Refunded, self::PartiallyRefunded, self::NoBalance];

    public function label(): string
    {
        return match ($this) {
            self::Analysing => 'Em análise',
            self::Refunded => 'Aceita, valor devolvido',
            self::PartiallyRefunded => 'Aceita, devolvida em parte',
            self::NoBalance => 'Aceita, sem saldo para devolver',
            self::Rejected => 'Não aceita',
            self::Cancelled => 'Cancelada por quem pagou',
            self::Expired => 'Encerrada sem resposta no prazo',
        };
    }

    /**
     * O que quem pagou lê sobre o resultado.
     */
    public function explanation(): string
    {
        return match ($this) {
            self::Analysing => 'O banco está analisando. O valor que havia na conta de quem recebeu está separado.',
            self::Refunded => 'O valor contestado voltou inteiro para a sua conta.',
            self::PartiallyRefunded => 'Voltou para a sua conta o que ainda havia na conta de quem recebeu.',
            self::NoBalance => 'Não havia saldo para devolver na conta de quem recebeu.',
            self::Rejected => 'O banco não reconheceu este caso como golpe. O Pix continua valendo.',
            self::Cancelled => 'Você desistiu desta contestação.',
            self::Expired => 'O banco não respondeu no prazo e o valor separado foi liberado para quem recebeu.',
        };
    }
}

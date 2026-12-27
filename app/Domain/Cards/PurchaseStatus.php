<?php

declare(strict_types=1);

namespace App\Domain\Cards;

enum PurchaseStatus: string
{
    case Authorized = 'authorized';
    case Captured = 'captured';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Authorized => 'Autorizada',
            self::Captured => 'Confirmada',
            self::Cancelled => 'Cancelada',
            self::Expired => 'Não confirmada',
            self::Declined => 'Recusada',
        };
    }

    /**
     * Por que a compra não pode mais mudar.
     */
    public function explanation(): string
    {
        return match ($this) {
            self::Authorized => 'Esta compra ainda espera a loja confirmar.',
            self::Captured => 'Esta compra já foi confirmada pela loja. Agora só com estorno ou contestação.',
            self::Cancelled => 'Esta compra já foi cancelada.',
            self::Expired => 'O prazo da loja para confirmar esta compra venceu.',
            self::Declined => 'Esta compra foi recusada.',
        };
    }
}

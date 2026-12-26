<?php

declare(strict_types=1);

namespace App\Domain\Fraud;

enum ReviewStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Denied = 'denied';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Em conferência',
            self::Approved => 'Aprovada',
            self::Rejected => 'Rejeitada',
            self::Expired => 'Prazo vencido',
            self::Denied => 'Recusada',
        };
    }
}

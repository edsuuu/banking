<?php

declare(strict_types=1);

namespace App\Domain\Fraud;

enum FraudRule: string
{
    case UnusualAmount = 'unusual_amount';
    case Velocity = 'velocity';
    case VelocityBurst = 'velocity_burst';
    case NewDestination = 'new_destination';
    case Night = 'night';
    case RecentCredentialChange = 'recent_credential_change';
    case FlaggedDestination = 'flagged_destination';

    public function label(): string
    {
        return match ($this) {
            self::UnusualAmount => 'Valor fora do hábito',
            self::Velocity => 'Muitas saídas seguidas',
            self::VelocityBurst => 'Rajada de saídas',
            self::NewDestination => 'Destino novo',
            self::Night => 'Período noturno',
            self::RecentCredentialChange => 'Acesso mudou há pouco',
            self::FlaggedDestination => 'Destino com golpe confirmado',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Pix;

enum MedSituation: string
{
    case Scam = 'scam';
    case AccountTakeover = 'account_takeover';
    case Coercion = 'coercion';
    case FraudulentAccess = 'fraudulent_access';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Scam => 'Golpe',
            self::AccountTakeover => 'Invasão da minha conta',
            self::Coercion => 'Fui obrigado a pagar',
            self::FraudulentAccess => 'Alguém usou meu aparelho ou minha senha',
            self::Other => 'Outro',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Scam => 'Alguém me enganou para eu mandar o dinheiro.',
            self::AccountTakeover => 'Entraram na minha conta e fizeram o Pix.',
            self::Coercion => 'Fiz o Pix sob ameaça ou violência.',
            self::FraudulentAccess => 'O Pix saiu sem eu ter autorizado.',
            self::Other => 'Conte o que houve na próxima etapa.',
        };
    }
}

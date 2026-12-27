<?php

declare(strict_types=1);

namespace App\Domain\Cards;

enum DisputeReason: string
{
    case NotRecognized = 'not_recognized';
    case NotReceived = 'not_received';
    case ChargedTwice = 'charged_twice';
    case WrongAmount = 'wrong_amount';
    case CancelledNotRefunded = 'cancelled_not_refunded';

    public function label(): string
    {
        return match ($this) {
            self::NotRecognized => 'Não reconheço esta compra',
            self::NotReceived => 'Não recebi o que comprei',
            self::ChargedTwice => 'Fui cobrado em dobro',
            self::WrongAmount => 'O valor está errado',
            self::CancelledNotRefunded => 'Cancelei e não fui estornado',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::NotRecognized => 'Não fui eu, nem alguém com o meu cartão. Bloqueie o cartão também.',
            self::NotReceived => 'A loja cobrou e não entregou.',
            self::ChargedTwice => 'A mesma compra entrou mais de uma vez.',
            self::WrongAmount => 'A loja cobrou mais do que o combinado.',
            self::CancelledNotRefunded => 'A loja aceitou o cancelamento e o valor não voltou.',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Pix;

/**
 * TransferNight só conta uso: a transferência entre pessoas segue o valor do limite noturno, com saldo à parte.
 */
enum PixLimitPeriod: string
{
    case Day = 'day';
    case Night = 'night';
    case Business = 'business';
    case TransferNight = 'transfer_night';

    public const array ADJUSTABLE = [self::Day, self::Night, self::Business];
}

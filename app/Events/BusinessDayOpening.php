<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Antes de qualquer rotina do dia. Existe porque quem escuta BusinessDayStarted roda na ordem em que o sistema de
 * arquivos lista as classes, e o bloqueio de valor precisa separar o dinheiro antes dos débitos automáticos.
 */
final readonly class BusinessDayOpening
{
    use Dispatchable;
}

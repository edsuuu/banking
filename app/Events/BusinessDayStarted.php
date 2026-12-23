<?php

declare(strict_types=1);

namespace App\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Um dia contábil começou. Se a rotina cair no meio, o mesmo dia é disparado de novo: cada efeito de quem
 * escuta precisa de chave própria. O dia só fecha depois de todos terminarem, então ninguém escuta por fila.
 */
final readonly class BusinessDayStarted
{
    use Dispatchable;

    public function __construct(public CarbonImmutable $date) {}
}

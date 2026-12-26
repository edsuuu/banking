<?php

declare(strict_types=1);

namespace App\Domain\Pix;

enum PixOrigin: string
{
    case Key = 'key';
    case Code = 'code';
    case Simulator = 'simulator';
}

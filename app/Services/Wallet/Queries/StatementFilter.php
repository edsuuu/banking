<?php

declare(strict_types=1);

namespace App\Services\Wallet\Queries;

use Carbon\CarbonImmutable;

final readonly class StatementFilter
{
    /**
     * @param  'credit'|'debit'|null  $direction
     */
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public ?string $direction = null,
        public ?string $kind = null,
    ) {}
}

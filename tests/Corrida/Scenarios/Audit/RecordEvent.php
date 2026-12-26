<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Audit;

use App\Domain\Audit\AuditAction;
use App\Services\Audit\AuditTrail;
use Tests\Corrida\Scenario;

final readonly class RecordEvent implements Scenario
{
    public function __construct(private AuditTrail $trail) {}

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{event: int}
     */
    public function run(int $index, array $arguments): array
    {
        return ['event' => $this->trail->record(AuditAction::RoleGranted, null, reason: "processo {$index}", after: ['process' => $index])->id];
    }
}

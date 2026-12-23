<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Consortium;

use App\Exceptions\Consortium\ConsortiumException;
use App\Models\ConsortiumQuota;
use App\Services\Consortium\BidService;
use Tests\Corrida\Scenario;

final readonly class PlaceBid implements Scenario
{
    public function __construct(private BidService $bids) {}

    /**
     * @param  array{quota_id: int, keys: list<string>}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        try {
            $this->bids->place(ConsortiumQuota::query()->findOrFail($arguments['quota_id']), 1, $arguments['keys'][$index % count($arguments['keys'])]);
        } catch (ConsortiumException) {
            return ['outcome' => 'recusado'];
        }

        return ['outcome' => 'retido'];
    }
}

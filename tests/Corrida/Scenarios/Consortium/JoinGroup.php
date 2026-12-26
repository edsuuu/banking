<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Consortium;

use App\Exceptions\Consortium\ConsortiumException;
use App\Models\ConsortiumGroup;
use App\Models\Wallet;
use App\Services\Consortium\ConsortiumService;
use Tests\Corrida\Scenario;

final readonly class JoinGroup implements Scenario
{
    public function __construct(private ConsortiumService $consortium) {}

    /**
     * @param  array{group_id: int, wallet_ids: list<int>}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $group = ConsortiumGroup::query()->findOrFail($arguments['group_id']);
        $wallet = Wallet::query()->findOrFail($arguments['wallet_ids'][$index % count($arguments['wallet_ids'])]);

        try {
            $this->consortium->join($wallet, $group, $group->months);
        } catch (ConsortiumException) {
            return ['outcome' => 'recusado'];
        }

        return ['outcome' => 'entrou'];
    }
}

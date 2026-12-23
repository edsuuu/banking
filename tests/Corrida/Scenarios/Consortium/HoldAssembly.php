<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Consortium;

use App\Exceptions\Consortium\ConsortiumException;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Services\Consortium\AssemblyService;
use App\Services\Consortium\BidService;
use Tests\Corrida\Scenario;

final readonly class HoldAssembly implements Scenario
{
    public function __construct(private AssemblyService $assemblies, private BidService $bids) {}

    /**
     * Com cancel_bid_id, metade dos processos tenta cancelar o lance enquanto a outra metade faz a assembleia.
     *
     * @param  array{group_id: int, cancel_bid_id: int|null}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        if (! is_null($arguments['cancel_bid_id']) && $index % 2 === 0) {
            return $this->cancel($arguments['cancel_bid_id']);
        }

        $assembly = $this->assemblies->hold(ConsortiumGroup::query()->findOrFail($arguments['group_id']));

        return ['outcome' => is_null($assembly) ? 'já feita' : 'realizada'];
    }

    /**
     * @return array{outcome: string}
     */
    private function cancel(int $bidId): array
    {
        try {
            $this->bids->cancel(ConsortiumBid::query()->findOrFail($bidId));
        } catch (ConsortiumException) {
            return ['outcome' => 'lance decidido'];
        }

        return ['outcome' => 'lance devolvido'];
    }
}

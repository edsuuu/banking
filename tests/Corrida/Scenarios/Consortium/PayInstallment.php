<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Consortium;

use App\Models\ConsortiumInstallment;
use App\Services\Consortium\ConsortiumService;
use Tests\Corrida\Scenario;

final readonly class PayInstallment implements Scenario
{
    public function __construct(private ConsortiumService $consortium) {}

    /**
     * @param  array{installment_ids: list<int>}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $installment = ConsortiumInstallment::query()->findOrFail($arguments['installment_ids'][$index % count($arguments['installment_ids'])]);

        return ['outcome' => "lançamento {$this->consortium->pay($installment)->id}"];
    }
}

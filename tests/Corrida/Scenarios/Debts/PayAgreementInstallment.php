<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Debts;

use App\Models\DebtAgreementInstallment;
use App\Services\Debts\AgreementService;
use Tests\Corrida\Scenario;

final readonly class PayAgreementInstallment implements Scenario
{
    public function __construct(private AgreementService $agreements) {}

    /**
     * @param  array{installment_ids: list<int>}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $this->agreements->pay(DebtAgreementInstallment::query()->findOrFail($arguments['installment_ids'][$index % count($arguments['installment_ids'])]));

        return ['outcome' => 'paga'];
    }
}

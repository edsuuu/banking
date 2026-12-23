<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Debts;

use App\Exceptions\Debts\DebtException;
use App\Models\DebtAgreement;
use App\Models\DebtAgreementInstallment;
use App\Services\Debts\AgreementService;
use Tests\Corrida\Scenario;

final readonly class BreakAgreement implements Scenario
{
    public function __construct(private AgreementService $agreements) {}

    /**
     * Metade dos processos quebra o acordo, como a rotina do dia, e a outra tenta pagar a parcela vencida.
     *
     * @param  array{agreement_id: int, installment_id: int}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        if ($index % 2 === 0) {
            $this->agreements->breakWhenOverdue(DebtAgreement::query()->findOrFail($arguments['agreement_id']));

            return ['outcome' => 'rotina'];
        }

        try {
            $this->agreements->pay(DebtAgreementInstallment::query()->findOrFail($arguments['installment_id']));

            return ['outcome' => 'pagou'];
        } catch (DebtException) {
            return ['outcome' => 'recusado'];
        }
    }
}

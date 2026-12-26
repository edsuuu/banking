<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Debts;

use App\Exceptions\Debts\DebtException;
use App\Exceptions\Loans\LoanException;
use App\Models\DebtAgreement;
use App\Models\LoanInstallment;
use App\Services\Debts\AgreementService;
use App\Services\Loans\LoanService;
use Tests\Corrida\Scenario;

final readonly class AcceptAgreement implements Scenario
{
    public function __construct(private AgreementService $agreements, private LoanService $loans) {}

    /**
     * Com loan_installment_id, metade dos processos tenta pagar a parcela original em vez de aceitar o acordo.
     *
     * @param  array{agreement_ids: list<int>, loan_installment_id?: int}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        try {
            if (isset($arguments['loan_installment_id']) && $index % 2 === 0) {
                $this->loans->pay(LoanInstallment::query()->findOrFail($arguments['loan_installment_id']));

                return ['outcome' => 'pagou'];
            }

            $this->agreements->accept(DebtAgreement::query()->findOrFail($arguments['agreement_ids'][$index % count($arguments['agreement_ids'])]));

            return ['outcome' => 'aceitou'];
        } catch (DebtException|LoanException) {
            return ['outcome' => 'recusado'];
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Debts;

use App\Models\Loan;
use App\Services\Debts\AgreementService;
use App\Services\Debts\AgreementSimulator;
use Tests\Corrida\Scenario;

final readonly class ProposeAgreement implements Scenario
{
    public function __construct(private AgreementService $agreements, private AgreementSimulator $simulator) {}

    /**
     * @param  array{loan_id: int}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $loan = Loan::query()->findOrFail($arguments['loan_id']);
        $this->agreements->propose($loan, $this->simulator->cash($loan));

        return ['outcome' => 'propôs'];
    }
}

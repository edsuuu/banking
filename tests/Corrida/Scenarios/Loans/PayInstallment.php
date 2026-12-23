<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Loans;

use App\Domain\Loans\InstallmentStatus;
use App\Models\LoanInstallment;
use App\Services\Loans\LoanService;
use Tests\Corrida\Scenario;

final readonly class PayInstallment implements Scenario
{
    public function __construct(private LoanService $loans) {}

    /**
     * @param  array{installment_ids: list<int>}  $arguments
     * @return array{outcome: string, transaction_id: int}
     */
    public function run(int $index, array $arguments): array
    {
        $installment = LoanInstallment::query()->findOrFail($arguments['installment_ids'][$index % count($arguments['installment_ids'])]);
        $transaction = $this->loans->pay($installment);

        return ['outcome' => $installment->refresh()->status === InstallmentStatus::Paid ? 'paga' : 'em aberto', 'transaction_id' => $transaction->id];
    }
}

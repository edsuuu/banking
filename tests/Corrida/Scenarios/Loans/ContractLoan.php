<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Loans;

use App\Domain\Loans\AmortizationSystem;
use App\Exceptions\Loans\LoanException;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Loans\LoanService;
use Tests\Corrida\Scenario;

final readonly class ContractLoan implements Scenario
{
    public function __construct(private LoanService $loans) {}

    /**
     * @param  array{wallet_id: int, cents: int, keys: list<string>}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $confirmation = RecentConfirmation::from(now()->getTimestamp());

        if (is_null($confirmation)) {
            return ['outcome' => 'sem confirmação'];
        }

        try {
            $loan = $this->loans->contract(
                Wallet::query()->findOrFail($arguments['wallet_id']),
                AmortizationSystem::Price,
                $arguments['cents'],
                12,
                $arguments['keys'][$index % count($arguments['keys'])],
                $confirmation,
            );
        } catch (LoanException) {
            return ['outcome' => 'recusado'];
        }

        return ['outcome' => "contrato {$loan->id}"];
    }
}

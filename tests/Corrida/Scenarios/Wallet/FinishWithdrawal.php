<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Wallet;

use App\Exceptions\Wallet\WalletException;
use App\Models\WithdrawalRequest;
use App\Services\Wallet\WalletService;
use Tests\Corrida\Scenario;

/**
 * Um terço liquida, um terço recusa e um terço cancela o mesmo saque.
 */
final readonly class FinishWithdrawal implements Scenario
{
    public function __construct(private WalletService $walletService) {}

    /**
     * @param  array{withdrawal_id: int}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $withdrawal = WithdrawalRequest::query()->findOrFail($arguments['withdrawal_id']);

        try {
            match ($index % 3) {
                0 => $this->walletService->processWithdrawal($withdrawal),
                1 => $this->walletService->rejectWithdrawal($withdrawal, 'Recusado'),
                default => $this->walletService->cancelWithdrawal($withdrawal, 'Cancelado'),
            };
        } catch (WalletException) {
            return ['outcome' => 'perdeu'];
        }

        return ['outcome' => 'passou'];
    }
}

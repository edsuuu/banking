<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Wallet;

use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Exceptions\Wallet\WalletException;
use App\Models\BankAccount;
use App\Models\Wallet;
use App\Models\WithdrawalMethod;
use App\Services\Bank\RecentConfirmation;
use App\Services\Wallet\WalletService;
use Tests\Corrida\Scenario;

final readonly class RequestWithdrawal implements Scenario
{
    public function __construct(private WalletService $walletService) {}

    /**
     * @param  array{wallet_id: int, cents: int, keys: list<string>}  $arguments
     * @return array{outcome: string, withdrawal_id?: int}
     */
    public function run(int $index, array $arguments): array
    {
        $wallet = Wallet::query()->findOrFail($arguments['wallet_id']);

        try {
            $withdrawal = $this->walletService->requestWithdrawal(
                $wallet,
                $arguments['cents'],
                WithdrawalMethod::pix()->id,
                BankAccount::query()->where('business_id', $wallet->business_id)->sole(),
                $arguments['keys'][$index],
                RecentConfirmation::from(now()->getTimestamp()) ?? throw new WalletException('Confirmação vencida.'),
            );
        } catch (InsufficientBalanceException) {
            return ['outcome' => 'sem saldo'];
        }

        return ['outcome' => 'feita', 'withdrawal_id' => $withdrawal->id];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Fraud;

use App\Exceptions\Fraud\OperationHeldException;
use App\Models\FraudReview;
use App\Models\User;
use App\Services\Fraud\FraudReviewService;
use App\Services\Wallet\WalletService;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithDatabaseSnapshot;
use Tests\Concerns\WithOperators;
use Tests\Feature\Pix\PixTestCase;

/**
 * Marina abre com R$ 5.000,00 e nunca fez saída. R$ 2.500,00 para um destino novo somam 60 pontos: fica em conferência.
 */
abstract class FraudTestCase extends PixTestCase
{
    use WithBankInvariants;
    use WithDatabaseSnapshot;
    use WithOperators;

    protected function setUp(): void
    {
        parent::setUp();

        config(['fraud.screening' => true]);
    }

    protected function transfer(int $cents, string $key = 'pedido-1', ?User $to = null): void
    {
        app(WalletService::class)->transfer($this->walletOf($this->marina), $this->walletOf($to ?? $this->bruno), $cents, $key, $this->justConfirmed());
    }

    protected function heldTransfer(int $cents = 250000, string $key = 'pedido-1'): FraudReview
    {
        try {
            $this->transfer($cents, $key);
            $this->fail('A transferência deveria ficar em conferência.');
        } catch (OperationHeldException) {
            return FraudReview::query()->latest('id')->firstOrFail();
        }
    }

    protected function approve(FraudReview $review, ?User $operator = null): void
    {
        app(FraudReviewService::class)->approve($review, self::NOTE, $operator ?? $this->operator(), $this->justConfirmed());
    }

    protected function reject(FraudReview $review, ?User $operator = null): void
    {
        app(FraudReviewService::class)->reject($review, self::NOTE, $operator ?? $this->operator(), $this->justConfirmed());
    }

    /**
     * @return array{int, int, int} livre, retido e total
     */
    protected function balances(User $user): array
    {
        return [$this->cents($user), $this->cents($user, 'held'), app(WalletService::class)->getTotalBalance($this->walletOf($user))];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Pix;

use App\Exceptions\Wallet\WalletException;
use App\Models\PixPayment;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Pix\PixRefundService;
use Tests\Corrida\Scenario;

final readonly class RefundPix implements Scenario
{
    public function __construct(private PixRefundService $refunds) {}

    /**
     * @param  array{payment_id: int, cents: int, keys: list<string>}  $arguments
     * @return array{outcome: string, refund_id?: int}
     */
    public function run(int $index, array $arguments): array
    {
        $payment = PixPayment::query()->findOrFail($arguments['payment_id']);

        try {
            $refund = $this->refunds->refund(
                Wallet::query()->findOrFail($payment->receiver_wallet_id),
                $payment,
                $arguments['cents'],
                $arguments['keys'][$index],
                RecentConfirmation::from(now()->getTimestamp()) ?? throw new WalletException('Confirmação vencida.'),
            );
        } catch (WalletException $exception) {
            return ['outcome' => str_contains($exception->getMessage(), 'resta devolver') ? 'passa do valor' : $exception->getMessage()];
        }

        return ['outcome' => 'feita', 'refund_id' => $refund->id];
    }
}

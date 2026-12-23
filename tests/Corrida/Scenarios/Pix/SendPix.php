<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Pix;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixOrigin;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Exceptions\Wallet\WalletException;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixPaymentService;
use Tests\Corrida\Scenario;

final readonly class SendPix implements Scenario
{
    public function __construct(private PixPaymentService $payments, private PixDirectoryService $directory) {}

    /**
     * @param  array{wallet_id: int, key: string, cents: int, keys: list<string>}  $arguments
     * @return array{outcome: string, payment_id?: int}
     */
    public function run(int $index, array $arguments): array
    {
        $key = PixKey::fromStored($arguments['key']);

        try {
            $payment = $this->payments->send(
                Wallet::query()->findOrFail($arguments['wallet_id']),
                $key,
                $this->directory->find($key) ?? throw new WalletException('Chave sem dono.'),
                $arguments['cents'],
                PixOrigin::Key,
                $arguments['keys'][$index],
                RecentConfirmation::from(now()->getTimestamp()) ?? throw new WalletException('Confirmação vencida.'),
            );
        } catch (InsufficientBalanceException) {
            return ['outcome' => 'sem saldo'];
        } catch (WalletException $exception) {
            return ['outcome' => str_contains($exception->getMessage(), 'limite') ? 'sem limite' : $exception->getMessage()];
        }

        return ['outcome' => 'feito', 'payment_id' => $payment->id];
    }
}

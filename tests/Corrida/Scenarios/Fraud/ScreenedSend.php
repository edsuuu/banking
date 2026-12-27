<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Fraud;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixOrigin;
use App\Exceptions\Fraud\OperationDeniedException;
use App\Exceptions\Fraud\OperationHeldException;
use App\Exceptions\Wallet\WalletException;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixPaymentService;
use App\Services\Wallet\WalletService;
use Tests\Corrida\Scenario;

/**
 * Envia com a triagem ligada, sem a regra nem o limite da noite, para o resultado ser o mesmo a qualquer hora. Destino com chave vai por
 * Pix, sem chave vai por transferência.
 */
final readonly class ScreenedSend implements Scenario
{
    public function __construct(private WalletService $wallets, private PixPaymentService $payments, private PixDirectoryService $directory) {}

    /**
     * @param  array{from: int, cents: int, destinations: list<array{wallet: int, key: string|null, request: string}>}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        config(['fraud.screening' => true, 'fraud.points.night' => 0, 'pix.limits.night' => config('pix.limits.day')]);
        $destination = $arguments['destinations'][$index];
        $from = Wallet::query()->findOrFail($arguments['from']);
        $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new WalletException('Confirmação vencida.');

        try {
            if (is_null($destination['key'])) {
                $this->wallets->transfer($from, Wallet::query()->findOrFail($destination['wallet']), $arguments['cents'], $destination['request'], $confirmation);
            } else {
                $key = PixKey::fromStored($destination['key']);
                $this->payments->send($from, $key, $this->directory->find($key)?->registrationId, $arguments['cents'], PixOrigin::Key, $destination['request'], $confirmation);
            }
        } catch (OperationHeldException) {
            return ['outcome' => 'segurado'];
        } catch (OperationDeniedException) {
            return ['outcome' => 'recusado'];
        }

        return ['outcome' => 'liberado'];
    }
}

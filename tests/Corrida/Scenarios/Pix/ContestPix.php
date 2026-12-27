<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Pix;

use App\Domain\Pix\MedSituation;
use App\Exceptions\Wallet\WalletException;
use App\Models\PixPayment;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Pix\PixMedService;
use App\Services\Pix\PixRefundService;
use Tests\Corrida\Scenario;

/**
 * Quem pagou contesta, em vários aparelhos, enquanto quem recebeu devolve aos poucos.
 */
final readonly class ContestPix implements Scenario
{
    public function __construct(private PixMedService $contests, private PixRefundService $refunds) {}

    /**
     * @param  array{payment: int, payer: int, contesting: int, cents: int}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $payment = PixPayment::query()->findOrFail($arguments['payment']);
        $isContesting = $index < $arguments['contesting'];

        try {
            if ($isContesting) {
                $this->contests->open(Wallet::query()->findOrFail($payment->payer_wallet_id), $payment, MedSituation::Scam, '', User::query()->findOrFail($arguments['payer']));
            } else {
                $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new WalletException('Confirmação vencida.');
                $this->refunds->refund(Wallet::query()->findOrFail($payment->receiver_wallet_id), $payment, $arguments['cents'], "devolucao-{$index}", $confirmation);
            }
        } catch (WalletException $exception) {
            return ['outcome' => match (true) {
                str_contains($exception->getMessage(), 'já foi contestado') => 'já contestado',
                str_contains($exception->getMessage(), 'em análise por contestação') => 'devolução parada',
                default => $exception->getMessage(),
            }];
        }

        return ['outcome' => $isContesting ? 'contestou' : 'devolveu'];
    }
}

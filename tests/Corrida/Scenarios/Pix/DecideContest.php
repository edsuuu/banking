<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Pix;

use App\Exceptions\Wallet\WalletException;
use App\Models\PixMedCase;
use App\Models\User;
use App\Services\Bank\RecentConfirmation;
use App\Services\Pix\PixMedService;
use Tests\Corrida\Scenario;

/**
 * Aceitar, não aceitar, desistir e vencer ao mesmo tempo.
 */
final readonly class DecideContest implements Scenario
{
    public function __construct(private PixMedService $contests) {}

    /**
     * @param  array{case: int, operator: int, payer: int}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $case = PixMedCase::query()->findOrFail($arguments['case']);
        $operator = User::query()->findOrFail($arguments['operator']);
        $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new WalletException('Confirmação vencida.');

        try {
            match ($index % 4) {
                0 => $this->contests->accept($case, 'Golpe confirmado', $operator, $confirmation),
                1 => $this->contests->reject($case, 'Não é golpe, é desacordo', $operator, $confirmation),
                2 => $this->contests->cancel($case->payer, $case, User::query()->findOrFail($arguments['payer'])),
                default => $this->contests->expire($case),
            };
        } catch (WalletException $exception) {
            return ['outcome' => $exception->getMessage()];
        }

        return ['outcome' => 'decidiu'];
    }
}

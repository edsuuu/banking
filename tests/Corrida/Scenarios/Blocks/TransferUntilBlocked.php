<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Blocks;

use App\Domain\Blocks\BlockType;
use App\Domain\Ledger\Posting;
use App\Exceptions\Blocks\AccountBlockedException;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Blocks\AccountBlockService;
use App\Services\Ledger\LedgerService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Corrida\Scenario;

/**
 * O processo zero bloqueia a conta no meio da corrida. Os outros transferem até a primeira recusa.
 */
final readonly class TransferUntilBlocked implements Scenario
{
    private const int SECONDS = 60;

    public function __construct(private LedgerService $ledger, private AccountBlockService $blocks) {}

    /**
     * @param  array{wallet: int, to: int, operator: int, type: string, cents: int|null}  $arguments
     * @return array{outcome: string, last_entry?: int, done?: int}
     */
    public function run(int $index, array $arguments): array
    {
        return $index === 0 ? $this->block($arguments) : $this->transfer($index, $arguments);
    }

    /**
     * O último débito é lido com a conta ainda travada: é o último que podia entrar.
     *
     * @param  array{wallet: int, to: int, operator: int, type: string, cents: int|null}  $arguments
     * @return array{outcome: string, last_entry: int}
     */
    private function block(array $arguments): array
    {
        usleep(300_000);

        return DB::transaction(function () use ($arguments): array {
            $this->blocks->block(
                Wallet::query()->findOrFail($arguments['wallet']),
                BlockType::from($arguments['type']),
                'security_check',
                'Corrida de bloqueio',
                $arguments['cents'],
                User::query()->findOrFail($arguments['operator']),
                RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('Confirmação vencida.'),
            );

            return ['outcome' => 'bloqueou', 'last_entry' => (int) LedgerEntry::query()->whereRelation('account', 'code', "customer:{$arguments['wallet']}")->max('id')];
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @param  array{wallet: int, to: int, operator: int, type: string, cents: int|null}  $arguments
     * @return array{outcome: string, done: int}
     */
    private function transfer(int $index, array $arguments): array
    {
        $stopAt = microtime(true) + self::SECONDS;

        for ($done = 0; microtime(true) < $stopAt; $done++) {
            try {
                $this->ledger->post("bloqueio-{$index}-{$done}", 'transfer', (new Posting)
                    ->debit("customer:{$arguments['wallet']}", 1, 'Transferência enviada')
                    ->credit("customer:{$arguments['to']}", 1, 'Transferência recebida'));
            } catch (AccountBlockedException) {
                return ['outcome' => 'recusada', 'done' => $done];
            }
        }

        return ['outcome' => 'nunca foi recusada', 'done' => $done];
    }
}

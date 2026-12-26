<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Ledger;

use App\Domain\Ledger\Posting;
use App\Services\Ledger\LedgerService;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Corrida\Scenario;

final readonly class RingTransfers implements Scenario
{
    public const int TRANSFERS_PER_PROCESS = 30;

    public function __construct(private LedgerService $ledger) {}

    /**
     * A semente é o número do processo: quem lança a corrida refaz a conta e sabe o saldo final de cada um.
     *
     * @param  list<string>  $accounts
     * @return list<array{from: string, to: string, cents: int}>
     */
    public static function moves(int $index, array $accounts): array
    {
        $randomizer = new Randomizer(new Mt19937($index));
        $moves = [];

        for ($step = 0; $step < self::TRANSFERS_PER_PROCESS; $step++) {
            [$from, $to] = $randomizer->shuffleArray($accounts);
            $moves[] = ['from' => $from, 'to' => $to, 'cents' => $randomizer->getInt(1, 3000)];
        }

        return $moves;
    }

    /**
     * @param  array{accounts: list<string>}  $arguments
     * @return array{done: int}
     */
    public function run(int $index, array $arguments): array
    {
        $done = 0;

        foreach (self::moves($index, $arguments['accounts']) as $step => $move) {
            $transaction = $this->ledger->post("anel-{$index}-{$step}", 'transfer_out', (new Posting)
                ->debit($move['from'], $move['cents'], 'Transferência enviada')
                ->credit($move['to'], $move['cents'], 'Transferência recebida'));

            $done += (int) $transaction->wasRecentlyCreated;
        }

        return ['done' => $done];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Models\LedgerAccount;
use App\Models\LedgerTransaction;
use Illuminate\Support\Facades\DB;
use Tests\Corrida\Scenarios\Ledger\NaiveTransfer;
use Tests\Corrida\Scenarios\Ledger\RingTransfers;
use Tests\Corrida\Scenarios\Ledger\TransferOnce;

final class LedgerRaceTest extends RaceTestCase
{
    private const int PROCESSES = 40;

    public function test_only_one_of_forty_processes_takes_the_last_hundred(): void
    {
        $from = $this->openAccount(10000);
        $to = $this->openAccount();

        $outcomes = $this->outcomes($this->race(TransferOnce::class, self::PROCESSES, [
            'keys' => array_map(fn (int $index): string => "ultimo-{$index}", range(0, self::PROCESSES - 1)),
            'cents' => [10000],
            'from' => $from,
            'to' => $to,
        ]));

        $this->assertEquals(['feita' => 1, 'sem saldo' => self::PROCESSES - 1], $outcomes);
        $this->assertSame([0, 10000], [$this->balance($from), $this->balance($to)]);
        $this->assertLedgerCloses();
    }

    public function test_the_naive_way_loses_money_in_the_same_race(): void
    {
        $from = $this->openAccount(10000);
        $to = $this->openAccount();

        $outcomes = $this->outcomes($this->race(NaiveTransfer::class, self::PROCESSES, ['cents' => 10000, 'from' => $from, 'to' => $to]));

        $this->assertGreaterThan(1, $outcomes['feita']);
        $this->artisan('bank:audit')->assertExitCode(1);
    }

    public function test_a_ring_of_1200_transfers_ends_with_the_exact_balances(): void
    {
        $opening = 5_000_000;
        $accounts = [];

        for ($count = 0; $count < 5; $count++) {
            $accounts[] = $this->openAccount($opening);
        }

        $expected = array_fill_keys($accounts, $opening);

        for ($index = 0; $index < self::PROCESSES; $index++) {
            foreach (RingTransfers::moves($index, $accounts) as $move) {
                $expected[$move['from']] -= $move['cents'];
                $expected[$move['to']] += $move['cents'];
            }
        }

        $results = $this->race(RingTransfers::class, self::PROCESSES, ['accounts' => $accounts]);

        $this->assertSame(1200, array_sum(array_column($results, 'done')));
        $this->assertSame($expected, array_combine($accounts, array_map($this->balance(...), $accounts)));
        $this->assertLedgerCloses();
    }

    public function test_the_same_key_in_forty_processes_moves_money_once(): void
    {
        $from = $this->openAccount(100000);
        $to = $this->openAccount();

        $results = $this->race(TransferOnce::class, self::PROCESSES, ['keys' => ['mesma-chave'], 'cents' => [1000], 'from' => $from, 'to' => $to]);

        $this->assertEquals(['feita' => 1, 'repetida' => self::PROCESSES - 1], $this->outcomes($results));
        $this->assertCount(1, array_unique(array_column($results, 'transaction')));
        $this->assertSame([99000, 1000], [$this->balance($from), $this->balance($to)]);
        $this->assertLedgerCloses();
    }

    public function test_the_same_key_with_other_data_is_refused_even_in_the_race(): void
    {
        $from = $this->openAccount(100000);
        $to = $this->openAccount();

        $outcomes = $this->outcomes($this->race(TransferOnce::class, self::PROCESSES, [
            'keys' => ['mesma-chave'],
            'cents' => [1000, 1000, 1000, 999],
            'from' => $from,
            'to' => $to,
        ]));

        $expected = $this->balance($to) === 1000
            ? ['feita' => 1, 'repetida' => 29, 'chave de outro pedido' => 10]
            : ['feita' => 1, 'repetida' => 9, 'chave de outro pedido' => 30];

        $this->assertEquals($expected, $outcomes);
        $this->assertContains($this->balance($to), [1000, 999]);
        $this->assertSame(1, LedgerTransaction::query()->where('idempotency_key', 'mesma-chave')->count());
        $this->assertLedgerCloses();
    }

    /**
     * Quem tem a chave perde por falta de saldo e a desfaz, com os outros já na fila. Segurar a conta antes da largada
     * garante a fila cheia. Se a fila for no índice da chave, no MySQL os que sobram se travam.
     */
    public function test_the_same_key_without_balance_is_refused_to_all_forty(): void
    {
        $from = $this->openAccount();
        $to = $this->openAccount();

        $workers = DB::transaction(function () use ($from, $to): array {
            LedgerAccount::query()->where('code', $from)->lockForUpdate()->sole();
            $workers = $this->start(TransferOnce::class, self::PROCESSES, ['keys' => ['mesma-chave'], 'cents' => [1000], 'from' => $from, 'to' => $to]);
            sleep(2);

            return $workers;
        });

        $this->assertEquals(['sem saldo' => self::PROCESSES], $this->outcomes(array_map($this->readResult(...), $workers)));
        $this->assertSame(0, LedgerTransaction::query()->where('idempotency_key', 'mesma-chave')->count());
        $this->assertLedgerCloses();
    }
}

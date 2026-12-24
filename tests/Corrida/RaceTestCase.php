<?php

declare(strict_types=1);

namespace Tests\Corrida;

use Illuminate\Support\Facades\DB;
use JsonException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\WithLedgerAccounts;
use Tests\TestCase;

/**
 * Corrida com processos de verdade. Em SQLite cada teste usa um arquivo em pasta temporária própria;
 * em PostgreSQL e MySQL, o banco que vier nas variáveis de ambiente.
 */
abstract class RaceTestCase extends TestCase
{
    use WithLedgerAccounts;

    private const int TIMEOUT_SECONDS = 120;

    private ?string $folder = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() === 'sqlite') {
            $this->folder = trim((new Process(['mktemp', '-d', '/tmp/banking-XXXXXX']))->mustRun()->getOutput());
            touch($this->databaseFile());
            config(['database.connections.sqlite.database' => $this->databaseFile()]);
            DB::purge();
        }

        $this->artisan('migrate:fresh')->run();
    }

    protected function tearDown(): void
    {
        DB::purge();

        if (! is_null($this->folder)) {
            foreach (['', '-wal', '-shm'] as $suffix) {
                @unlink($this->databaseFile().$suffix);
            }

            rmdir($this->folder);
        }

        parent::tearDown();
    }

    /**
     * Sobe os processos, espera todos conectarem e dá a largada no mesmo instante.
     *
     * @param  class-string<Scenario>  $scenario
     * @param  array<string, mixed>  $arguments
     * @return list<array<string, mixed>>
     *
     * @throws JsonException
     */
    protected function race(string $scenario, int $processes, array $arguments): array
    {
        $gate = [];
        $workers = [];

        try {
            for ($index = 0; $index < $processes; $index++) {
                $gate[$index] = new InputStream;
                $workers[$index] = new Process(
                    [PHP_BINARY, __DIR__.'/worker.php', $scenario, (string) $index, json_encode($arguments, JSON_THROW_ON_ERROR)],
                    base_path(),
                    is_null($this->folder) ? [] : ['DB_DATABASE' => $this->databaseFile()],
                    $gate[$index],
                    self::TIMEOUT_SECONDS,
                );
                $workers[$index]->start();
            }

            foreach ($workers as $worker) {
                $this->waitUntilReady($worker);
            }

            $startsAt = microtime(true) + 0.3;

            foreach ($gate as $input) {
                $input->write("{$startsAt}\n");
                $input->close();
            }

            // O Symfony só entrega a entrada quando alguém pergunta pelo processo.
            while (microtime(true) < $startsAt) {
                foreach ($workers as $worker) {
                    $worker->isRunning();
                }
            }

            return array_map($this->readResult(...), $workers);
        } finally {
            foreach ($workers as $worker) {
                $worker->stop(0);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $results
     * @return array<string, int>
     */
    protected function outcomes(array $results): array
    {
        return array_count_values(array_column($results, 'outcome'));
    }

    protected function assertLedgerCloses(): void
    {
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    private function waitUntilReady(Process $worker): void
    {
        while (! str_contains($worker->getOutput(), "pronto\n")) {
            $worker->checkTimeout();

            if (! $worker->isRunning()) {
                $this->fail("O processo da corrida caiu antes da largada:\n{$worker->getOutput()}{$worker->getErrorOutput()}");
            }

            usleep(2000);
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    private function readResult(Process $worker): array
    {
        $exitCode = $worker->wait();
        $result = explode("pronto\n", $worker->getOutput(), 2)[1];

        if ($exitCode !== 0 || ! json_validate($result)) {
            $this->fail("O processo da corrida falhou, com saída {$exitCode}:\n{$worker->getOutput()}{$worker->getErrorOutput()}");
        }

        return json_decode($result, true, flags: JSON_THROW_ON_ERROR);
    }

    private function databaseFile(): string
    {
        return "{$this->folder}/corrida.sqlite";
    }
}

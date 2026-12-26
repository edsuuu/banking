<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Models\LedgerAccount;
use App\Models\Loan;
use Illuminate\Support\Facades\DB;
use JsonException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\WithLedgerAccounts;
use Tests\TestCase;
use Throwable;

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
            config(['database.connections.sqlite.database' => $this->databaseFile()]);
        }

        $this->freshDatabase();
    }

    /**
     * Banco zerado. No SQLite o arquivo sai junto com o diário: o migrate:fresh sozinho só esvazia o arquivo, e o
     * diário velho aplicado por cima corrompe o banco.
     */
    protected function freshDatabase(): void
    {
        DB::purge();

        if (! is_null($this->folder)) {
            $this->deleteDatabaseFiles();
            touch($this->databaseFile());
        }

        $this->artisan('migrate:fresh')->run();
    }

    protected function tearDown(): void
    {
        DB::purge();

        if (! is_null($this->folder)) {
            $this->deleteDatabaseFiles();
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
        $workers = $this->start($scenario, $processes, $arguments);

        try {
            return array_map($this->readResult(...), $workers);
        } finally {
            foreach ($workers as $worker) {
                $worker->stop(0);
            }
        }
    }

    /**
     * Segura a conta de um cliente, solta um processo que precisa dela e confere que ele espera sem segurar nenhuma
     * outra, nem empréstimo. Quem espera segurando um deles se trava com quem o pediu.
     *
     * @param  class-string<Scenario>  $scenario
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    protected function waitingFor(string $code, string $scenario, array $arguments): array
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('O SQLite aceita uma escrita por vez: não há ordem de trava para conferir.');
        }

        $worker = DB::transaction(function () use ($code, $scenario, $arguments): Process {
            LedgerAccount::query()->where('code', $code)->lockForUpdate()->sole();
            [$worker] = $this->start($scenario, 1, $arguments);
            sleep(2);
            $this->assertTrue($worker->isRunning());
            LedgerAccount::query()->lock('for update nowait')->get();
            Loan::query()->lock('for update nowait')->get();

            return $worker;
        });

        return $this->readResult($worker);
    }

    /**
     * Como race(), mas devolve os processos ainda rodando: quem chama encerra cada um.
     *
     * @param  class-string<Scenario>  $scenario
     * @param  array<string, mixed>  $arguments
     * @return list<Process>
     *
     * @throws JsonException
     */
    protected function start(string $scenario, int $processes, array $arguments): array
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
        } catch (Throwable $exception) {
            foreach ($workers as $worker) {
                $worker->stop(0);
            }

            throw $exception;
        }

        return $workers;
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
    protected function readResult(Process $worker): array
    {
        $exitCode = $worker->wait();
        $result = explode("pronto\n", $worker->getOutput(), 2)[1];

        if ($exitCode !== 0 || ! json_validate($result)) {
            $this->fail("O processo da corrida falhou, com saída {$exitCode}:\n{$worker->getOutput()}{$worker->getErrorOutput()}");
        }

        return json_decode($result, true, flags: JSON_THROW_ON_ERROR);
    }

    private function deleteDatabaseFiles(): void
    {
        foreach (['', '-wal', '-shm'] as $suffix) {
            @unlink($this->databaseFile().$suffix);
        }
    }

    private function databaseFile(): string
    {
        return "{$this->folder}/corrida.sqlite";
    }
}

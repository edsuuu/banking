<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Domain\Audit\AuditAction;
use App\Models\AuditEvent;
use App\Services\Audit\AuditTrail;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Corrida\Scenarios\Audit\RecordEvent;

/**
 * Mexe na trilha por fora, o que pede derrubar gatilho. Fica nesta suíte porque ela roda nos três bancos e cada teste
 * tem o banco só dele.
 */
final class AuditTrailTest extends RaceTestCase
{
    private const int PROCESSES = 40;

    public function test_forty_processes_leave_forty_lines_in_a_chain_that_closes(): void
    {
        $results = $this->race(RecordEvent::class, self::PROCESSES, []);

        $this->assertCount(self::PROCESSES, array_unique(array_column($results, 'event')));
        $this->assertSame(self::PROCESSES, AuditEvent::query()->count());
        $this->assertTrailCloses(self::PROCESSES);
    }

    public function test_the_database_refuses_to_change_or_delete_an_event(): void
    {
        $this->events();

        foreach ([fn (): int => DB::table('audit_events')->update(['reason' => 'outro']), fn (): int => DB::table('audit_events')->delete()] as $statement) {
            try {
                $statement();
                $this->fail('O banco deixou mexer na trilha.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('audit_events so aceita acrescimo', $exception->getMessage());
            }
        }

        $this->assertTrailCloses(4);
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('changes')]
    public function test_a_changed_event_is_reported_by_id(array $change): void
    {
        $ids = $this->events();
        $this->dropTriggers();
        DB::table('audit_events')->where('id', $ids[1])->update($change);

        $this->assertViolation("evento de auditoria {$ids[1]} foi alterado");
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function changes(): array
    {
        return [
            'motivo' => [['reason' => 'outro']],
            'quem fez' => [['actor_id' => 99]],
            'conta' => [['wallet_id' => 8]],
            'quando' => [['occurred_at' => '2020-01-01T00:00:00.000000Z']],
            'depois' => [['after' => '{"process":7}']],
            'de onde' => [['ip' => '10.0.0.1']],
        ];
    }

    public function test_an_event_deleted_from_the_middle_is_reported_by_its_neighbours(): void
    {
        $ids = $this->events();
        $this->dropTriggers();
        DB::table('audit_events')->where('id', $ids[1])->delete();

        $this->assertViolation("evento de auditoria {$ids[2]} não continua o evento {$ids[0]}");
    }

    public function test_the_last_event_deleted_is_reported_by_id(): void
    {
        $ids = $this->events();
        $this->dropTriggers();
        DB::table('audit_events')->where('id', $ids[3])->delete();

        $this->assertViolation("deveria ser o {$ids[3]} e é o {$ids[2]}");
    }

    public function test_deleting_the_whole_trail_is_reported(): void
    {
        $ids = $this->events();
        $this->dropTriggers();
        DB::table('audit_events')->delete();

        $this->assertViolation("deveria ser o {$ids[3]} e é nenhum");
    }

    /**
     * @return list<int>
     */
    private function events(): array
    {
        return array_map(fn (int $number): int => app(AuditTrail::class)
            ->record(AuditAction::BlockCreated, null, walletId: 7, reason: "Evento {$number}, com acentuação e \"aspas\"", after: ['z' => $number, 'a' => null, 'ç' => 'ã/é'])->id, range(1, 4));
    }

    private function dropTriggers(): void
    {
        $triggers = DB::getDriverName() === 'pgsql' ? ['audit_events_append_only ON audit_events'] : ['audit_events_no_update', 'audit_events_no_delete'];

        foreach ($triggers as $trigger) {
            DB::unprepared("DROP TRIGGER {$trigger}");
        }
    }

    private function assertTrailCloses(int $events): void
    {
        $this->artisan('bank:audit')
            ->expectsOutput('0 lançamentos conferidos. O livro-caixa fecha.')
            ->expectsOutput("{$events} eventos de auditoria conferidos. A trilha fecha.")
            ->assertExitCode(0);
    }

    private function assertViolation(string $message): void
    {
        $this->artisan('bank:audit')->expectsOutputToContain($message)->assertExitCode(1);
    }
}

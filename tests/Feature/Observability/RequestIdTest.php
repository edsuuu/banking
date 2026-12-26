<?php

declare(strict_types=1);

namespace Tests\Feature\Observability;

use App\Models\User;
use App\Services\Bank\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithConsoleEvents;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\ReadsLogs;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class RequestIdTest extends TestCase
{
    use ReadsLogs;
    use RefreshDatabase;
    use WithConsoleEvents;
    use WithHolders;

    private User $marina;

    protected function setUp(): void
    {
        parent::setUp();

        $this->marina = $this->holderWithAccount();
        $this->captureLogs();

        Route::middleware(['web', 'auth'])->get('/teste/log', function (): string {
            Log::channel('banking')->info('[INFO] primeiro');
            Log::channel('operator')->info('[INFO] segundo');
            dispatch(fn () => Log::channel('banking')->info('[INFO] na fila'));

            return 'ok';
        });
    }

    public function test_every_log_of_a_request_carries_the_id_of_the_response(): void
    {
        $requestId = $this->visit()->headers->get('X-Request-Id');

        $this->assertTrue(Str::isUuid($requestId));

        foreach (['banking', 'operator'] as $channel) {
            [$line] = $this->logged($channel);
            $this->assertEquals(['request_id' => $requestId, 'user_id' => $this->marina->id], $this->identity($line));
            $this->assertSame($channel, $line['channel']);
        }

        $this->assertNotSame($requestId, $this->visit()->headers->get('X-Request-Id'));
    }

    public function test_the_header_sent_from_outside_is_ignored(): void
    {
        $response = $this->visit(['X-Request-Id' => 'escolhido-por-mim']);

        $this->assertNotSame('escolhido-por-mim', $response->headers->get('X-Request-Id'));
        $this->assertStringNotContainsString('escolhido-por-mim', json_encode($this->logged('banking'), JSON_THROW_ON_ERROR));
    }

    public function test_a_queued_job_logs_with_the_id_of_the_request_that_queued_it(): void
    {
        config(['queue.default' => 'database']);
        $requestId = $this->visit()->headers->get('X-Request-Id');
        Context::flush();

        Artisan::call('queue:work', ['--once' => true]);

        $queued = $this->logged('banking')[1];
        $this->assertSame('[INFO] na fila', $queued['message']);
        $this->assertSame($requestId, $queued['extra']['request_id']);
    }

    public function test_the_logs_of_the_daily_routine_carry_one_run_id_and_the_date_of_each_day(): void
    {
        $businessDate = app(BusinessDate::class);
        $start = $businessDate->today();
        $businessDate->advance(3);

        $this->artisan('bank:run-day')->assertExitCode(0);
        Log::channel('banking')->info('[INFO] depois');

        $lines = $this->logged('banking');
        $after = array_pop($lines);
        $this->assertCount(3, $lines);
        $this->assertCount(1, array_unique(array_column(array_column($lines, 'extra'), 'run_id')));
        $this->assertTrue(Str::isUuid($lines[0]['extra']['run_id']));
        $this->assertSame(
            array_map(fn (int $day): string => $start->addDays($day)->toDateString(), [1, 2, 3]),
            array_column(array_column($lines, 'extra'), 'business_date'),
        );
        $this->assertArrayNotHasKey('business_date', $after['extra']);
    }

    /**
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function visit(array $headers = []): TestResponse
    {
        return $this->actingAs($this->marina)->get('/teste/log', $headers)->assertOk();
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function identity(array $line): array
    {
        return array_intersect_key($line['extra'], ['request_id' => true, 'user_id' => true]);
    }
}

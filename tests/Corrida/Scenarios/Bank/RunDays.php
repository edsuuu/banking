<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Bank;

use App\Domain\Ledger\Posting;
use App\Events\BusinessDayStarted;
use App\Services\Ledger\LedgerService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Tests\Corrida\Scenario;

final readonly class RunDays implements Scenario
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * @param  array{customer: string}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        Event::listen(BusinessDayStarted::class, fn (BusinessDayStarted $event) => $this->ledger->post("taxa-{$event->date->toDateString()}", 'fee', (new Posting)
            ->debit($arguments['customer'], 100, 'Taxa do dia')
            ->credit('admin_fee_income', 100, 'Taxa do dia')));

        return ['outcome' => (string) Artisan::call('bank:run-day')];
    }
}

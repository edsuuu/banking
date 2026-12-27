<?php

declare(strict_types=1);

namespace App\Livewire\Operator;

use App\Domain\Money;
use App\Livewire\Concerns\ActsAsOperator;
use App\Livewire\Concerns\MovesMoney;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\HealthReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Component;

final class Health extends Component
{
    use ActsAsOperator;
    use MovesMoney;

    private const array CHANNELS = [
        'banking' => 'Dinheiro',
        'cards' => 'Cartão',
        'fraud' => 'Antifraude e contestações',
        'operator' => 'Operação',
        'audit' => 'Auditoria',
        'auth' => 'Acesso',
        'single' => 'Resto do sistema',
    ];

    public function check(): void
    {
        $this->limitActions('audit');
        Artisan::call('bank:audit');
    }

    private function age(?CarbonInterface $since): string
    {
        return is_null($since) ? 'Nada esperando' : "Mais antigo: {$since->diffForHumans()}";
    }

    public function render(HealthReport $report, BusinessDate $businessDate): View
    {
        $movements = $report->movements();
        $held = $report->held();
        $jobs = $report->jobs();
        $routine = $report->routine();
        $audit = $report->audit();
        $errors = $report->errors();

        return view('livewire.operator.health', [
            'today' => $businessDate->today()->format('d/m/Y'),
            'audit' => is_null($audit) ? null : [...$audit, 'at' => CarbonImmutable::parse($audit['at'])->format('d/m/Y \à\s H:i')],
            'routine' => [
                'lastDay' => $routine['lastDay']->format('d/m/Y'),
                'isLate' => $routine['daysLate'] > 0,
                'text' => match ($routine['daysLate']) {
                    0 => 'Em dia',
                    1 => 'Atrasada 1 dia',
                    default => "Atrasada {$routine['daysLate']} dias",
                },
            ],
            'queues' => array_map(fn (array $queue): array => [...$queue, 'age' => $this->age($queue['oldest'])], $report->queues()),
            'heldTotal' => Money::label(array_sum($held)),
            'held' => array_map(Money::label(...), [
                'Saques' => $held['withdrawals'],
                'Lances de consórcio' => $held['bids'],
                'Antifraude' => $held['reviews'],
                'Bloqueios' => $held['blocks'],
                'Outros' => $held['others'],
            ]),
            'refusals' => $report->refusals(),
            'jobs' => [...$jobs, 'age' => $this->age($jobs['oldest'])],
            'errorsTotal' => array_sum($errors),
            'channels' => array_combine(self::CHANNELS, array_map(fn (string $channel): int => $errors[$channel], array_keys(self::CHANNELS))),
            'movements' => $movements,
            'movementsToday' => ['total' => array_sum(array_column($movements, 'today')), 'moved' => Money::label(array_sum(array_column($movements, 'todayCents')))],
            'movementsWeek' => ['total' => array_sum(array_column($movements, 'week')), 'moved' => Money::label(array_sum(array_column($movements, 'weekCents')))],
        ]);
    }
}

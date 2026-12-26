<?php

declare(strict_types=1);

namespace App\Livewire\Operator;

use App\Domain\Blocks\BlockStatus;
use App\Domain\Money;
use App\Livewire\Concerns\ActsAsOperator;
use App\Models\AccountBlock;
use App\Models\AuditEvent;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\HealthCheck;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Dashboard extends Component
{
    use ActsAsOperator;

    private const int OLDEST_SHOWN = 5;

    /**
     * @return list<array{url: string, holder: string, number: string|null, type: string, reason: string, since: string}>
     */
    private function oldest(): array
    {
        return array_values(AccountBlock::query()
            ->with('wallet.business')
            ->where('status', BlockStatus::Active)
            ->oldest('id')
            ->limit(self::OLDEST_SHOWN)
            ->get()
            ->map(fn (AccountBlock $block): array => [
                'url' => route('operator.accounts.show', $block->wallet_id),
                'holder' => $block->wallet->business->holderName(),
                'number' => $block->wallet->number,
                'type' => $block->type->label(),
                'reason' => $block->publicReason(),
                'since' => $block->created_at->format('d/m/Y'),
            ])
            ->all());
    }

    public function render(BusinessDate $businessDate, HealthCheck $health): View
    {
        $active = AccountBlock::query()->where('status', BlockStatus::Active);
        $pending = (int) (clone $active)->sum('pending_cents');
        $daysLate = $businessDate->daysLate();

        return view('livewire.operator.dashboard', [
            'counters' => [
                ['label' => 'Bloqueios ativos', 'value' => (string) (clone $active)->count()],
                ['label' => 'Contas bloqueadas', 'value' => (string) (clone $active)->distinct()->count('wallet_id')],
                ['label' => 'Separado por bloqueio', 'value' => Money::label((int) (clone $active)->sum('amount_cents') - $pending)],
                ['label' => 'Falta separar', 'value' => Money::label($pending)],
            ],
            'isHealthy' => $health->isHealthy(),
            'routine' => match ($daysLate) {
                0 => 'rotina do dia em dia',
                1 => 'rotina do dia atrasada 1 dia',
                default => "rotina do dia atrasada {$daysLate} dias",
            },
            'auditEvents' => AuditEvent::query()->count(),
            'oldest' => $this->oldest(),
        ]);
    }
}

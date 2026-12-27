<?php

declare(strict_types=1);

namespace App\Livewire\Operator;

use App\Domain\Blocks\BlockStatus;
use App\Domain\Cards\DisputeStatus;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Money;
use App\Domain\Pix\MedStatus;
use App\Livewire\Concerns\ActsAsOperator;
use App\Models\AccountBlock;
use App\Models\AuditEvent;
use App\Models\CardDispute;
use App\Models\FraudReview;
use App\Models\PixMedCase;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\HealthCheck;
use Carbon\CarbonInterface;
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
                'reason' => is_null($block->origin_type) ? $block->publicReason() : 'Pix recebido e contestado',
                'since' => $block->created_at->format('d/m/Y'),
            ])
            ->all());
    }

    /**
     * O que venceu sem resposta é falha do banco, não da pessoa: fica contado aqui para sempre.
     *
     * @return list<array{label: string, value: string, detail: string, url: string|null}>
     */
    private function queues(): array
    {
        $reviews = FraudReview::query()->where('status', ReviewStatus::Pending);
        $contests = PixMedCase::query()->where('status', MedStatus::Analysing);
        $disputes = CardDispute::query()->where('status', DisputeStatus::Open);
        $expired = FraudReview::query()->where('status', ReviewStatus::Expired)->count()
            + PixMedCase::query()->where('status', MedStatus::Expired)->count()
            + CardDispute::query()->where('status', DisputeStatus::WonByTimeout)->count();

        return [
            [
                'label' => 'Operações em conferência',
                'value' => (string) (clone $reviews)->count(),
                'detail' => $this->nextDeadline($reviews->oldest('expires_on')->first()?->expires_on),
                'url' => route('operator.reviews.index'),
            ],
            [
                'label' => 'Pix contestados',
                'value' => (string) (clone $contests)->count(),
                'detail' => $this->nextDeadline($contests->oldest('analysis_due_on')->first()?->analysis_due_on),
                'url' => route('operator.contestations.index'),
            ],
            [
                'label' => 'Compras contestadas',
                'value' => (string) (clone $disputes)->count(),
                'detail' => $this->nextDeadline($disputes->oldest('due_on')->first()?->due_on),
                'url' => route('operator.contestations.cards'),
            ],
            ['label' => 'Venceram sem resposta do banco', 'value' => (string) $expired, 'detail' => 'Operações e contestações, desde o começo', 'url' => null],
        ];
    }

    private function nextDeadline(?CarbonInterface $day): string
    {
        return is_null($day) ? 'Nada esperando' : "A mais antiga, até {$day->format('d/m/Y')}";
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
            'queues' => $this->queues(),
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

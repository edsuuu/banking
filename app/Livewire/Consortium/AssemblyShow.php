<?php

declare(strict_types=1);

namespace App\Livewire\Consortium;

use App\Domain\Consortium\BidStatus;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\ConsortiumAssembly;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumQuota;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class AssemblyShow extends Component
{
    use MovesMoney;
    use PresentsConsortium;

    #[Locked]
    public int $groupId = 0;

    #[Locked]
    public int $number = 0;

    public function mount(string|int $group, string|int $number): void
    {
        [$this->groupId, $this->number] = [(int) $group, (int) $number];
    }

    /**
     * Os lances que chegaram à assembleia, do maior para o menor. Quem cancelou antes não entrou nela.
     *
     * @return list<array<string, mixed>>
     */
    private function bids(ConsortiumGroup $group): array
    {
        $bids = ConsortiumBid::query()->with('quota')
            ->where('assembly_number', $this->number)
            ->where('status', '!=', BidStatus::Cancelled)
            ->whereRelation('quota', 'consortium_group_id', $group->id)
            ->orderByDesc('amount_cents')->orderBy('id')->get();

        return array_values($bids->map(fn (ConsortiumBid $bid): array => [
            'id' => $bid->id,
            'quota' => $bid->quota->number,
            'count' => $bid->installment_count,
            'amount' => Money::label($bid->amount_cents),
            'share' => $this->shareOf($bid->amount_cents, $group->credit_cents),
            'isWinner' => $bid->status === BidStatus::Won,
            'status' => $bid->status->label(),
        ])->all());
    }

    /**
     * O que só a última assembleia tem.
     *
     * @return array<string, mixed>
     */
    private function closing(ConsortiumGroup $group, ConsortiumAssembly $assembly): array
    {
        $shares = $group->quotas->whereNotNull('reserve_share_cents');

        return [
            'refunds' => $group->quotas->filter(fn (ConsortiumQuota $quota): bool => $quota->isExcluded())
                ->map(fn (ConsortiumQuota $quota): array => ['quota' => $quota->number, 'amount' => Money::label((int) $quota->refund_cents)])->values()->all(),
            'shareCount' => $shares->count(),
            'share' => $shares->isEmpty() ? null : Money::label((int) $shares->last()?->reserve_share_cents),
            'shareTotal' => Money::label((int) $shares->sum('reserve_share_cents')),
            'reserveUsed' => $assembly->reserve_used_cents > 0 ? Money::label($assembly->reserve_used_cents) : null,
            'advance' => $assembly->advance_cents > 0 ? Money::label($assembly->advance_cents) : null,
        ];
    }

    public function render(): View
    {
        $wallet = $this->account();
        $group = ConsortiumGroup::query()->with('quotas')->findOrFail($this->groupId);
        $assembly = $group->assemblies()->where('number', $this->number)->firstOrFail();
        $winners = $group->quotas->where('contemplated_assembly', $assembly->number)->keyBy('number');
        $order = array_values(array_filter($assembly->draw_order, fn (int $number): bool => $winners->has($number)));

        return view('livewire.consortium.assembly-show', [
            'group' => $group,
            'assembly' => $assembly,
            'credit' => Money::label($group->credit_cents),
            'fundBefore' => Money::label($assembly->fund_before_cents),
            'reserveBefore' => Money::label($assembly->reserve_before_cents),
            'fundAfter' => Money::label($assembly->fund_after_cents),
            'reserveAfter' => Money::label($assembly->reserve_after_cents),
            'winners' => array_map(fn (int $number): array => ['number' => $number, 'form' => $winners->get($number)?->contemplation_form?->label()], $order),
            'winnerNumbers' => $order,
            'mine' => $group->quotas->firstWhere('wallet_id', $wallet->id),
            'bids' => $this->bids($group),
            'closing' => $assembly->number === $group->months ? $this->closing($group, $assembly) : null,
        ]);
    }
}

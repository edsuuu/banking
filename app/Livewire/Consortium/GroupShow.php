<?php

declare(strict_types=1);

namespace App\Livewire\Consortium;

use App\Domain\Loans\Rate;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\ConsortiumAssembly;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumQuota;
use App\Models\Wallet;
use App\Services\Consortium\ConsortiumService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class GroupShow extends Component
{
    use MovesMoney;
    use PresentsConsortium;

    #[Locked]
    public int $groupId = 0;

    #[Locked]
    public int $seenInstallments = 0;

    public function mount(string|int $group): void
    {
        $this->groupId = (int) $group;
        $this->seenInstallments = $this->remaining($this->group());
    }

    /**
     * Na recusa, a tela já mostra o plano de agora: o clique seguinte vale para o que a pessoa acabou de ler.
     *
     * @throws ValidationException
     */
    public function join(ConsortiumService $consortium): void
    {
        $this->limitActions('join');
        [$wallet, $group, $seen] = [$this->account(), $this->group(), $this->seenInstallments];
        $this->seenInstallments = $this->remaining($group);

        $quota = $this->moveMoney('join', fn (): ConsortiumQuota => $consortium->join($wallet, $group, $seen));

        session()->flash('consortium', "A cota {$quota->number} é sua. A primeira parcela vence em {$group->dueDate($group->nextAssembly())->format('d/m/Y')} e sai do seu saldo nesse dia.");
        $this->redirectRoute('consortium.quota', $quota->id, navigate: true);
    }

    private function group(): ConsortiumGroup
    {
        return ConsortiumGroup::query()->findOrFail($this->groupId);
    }

    private function remaining(ConsortiumGroup $group): int
    {
        return $group->months - $group->held_assemblies;
    }

    /**
     * @return array<string, mixed>
     */
    private function offer(ConsortiumGroup $group): array
    {
        $plan = $group->planForNewQuota();
        $last = $plan[count($plan) - 1];

        return [
            'count' => count($plan),
            'installment' => Money::label(array_sum($plan[0])),
            'last' => $last === $plan[0] ? null : Money::label(array_sum($last)),
            'parts' => $this->parts($plan[0], $group->credit_cents),
            'share' => $this->shareOf(array_sum($plan[0]), $group->credit_cents),
            'total' => Money::label(array_sum(array_map(array_sum(...), $plan))),
            'firstDue' => $group->dueDate($group->nextAssembly())->format('d/m/Y'),
        ];
    }

    /**
     * @return Collection<int, array{number: int, isMine: bool, state: string, label: string}>
     */
    private function board(ConsortiumGroup $group, Wallet $wallet): Collection
    {
        return $group->quotas->toBase()->map(fn (ConsortiumQuota $quota): array => [
            'number' => $quota->number,
            'isMine' => $quota->wallet_id === $wallet->id,
            'state' => match (true) {
                is_null($quota->wallet_id) => 'free',
                $quota->isContemplated() => 'contemplated',
                $quota->isExcluded() => 'excluded',
                default => 'waiting',
            },
            'label' => match (true) {
                is_null($quota->wallet_id) => 'livre',
                $quota->isContemplated() => "contemplada na assembleia {$quota->contemplated_assembly}",
                $quota->isExcluded() => 'excluída no encerramento',
                default => 'à espera',
            },
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function assemblies(ConsortiumGroup $group): array
    {
        $contemplated = $group->quotas->groupBy('contemplated_assembly');

        return array_values($group->assemblies->sortByDesc('number')->map(fn (ConsortiumAssembly $assembly): array => [
            'number' => $assembly->number,
            'heldOn' => $assembly->held_on->format('d/m/Y'),
            'url' => route('consortium.assembly', [$group->id, $assembly->number]),
            'winners' => $contemplated->get($assembly->number)?->pluck('number')->implode(', '),
            'before' => Money::digits($assembly->fund_before_cents),
            'after' => Money::digits($assembly->fund_after_cents),
        ])->all());
    }

    public function render(ConsortiumService $consortium): View
    {
        $wallet = $this->account();
        $group = $this->group()->load(['quotas', 'assemblies']);
        $board = $this->board($group, $wallet);

        return view('livewire.consortium.group-show', [
            'group' => $group,
            'credit' => Money::label($group->credit_cents),
            'adminFee' => Rate::percent($group->admin_fee_ppm),
            'reserveRate' => Rate::percent($group->reserve_ppm),
            'fund' => Money::label($group->fundCents()),
            'reserve' => Money::label($group->reserveCents()),
            'advance' => $group->advanceCents() > 0 ? Money::label($group->advanceCents()) : null,
            'nextAssembly' => $group->isClosed() ? null : $group->assemblyDate($group->nextAssembly())->format('d/m/Y'),
            'refusal' => $consortium->refusal($wallet, $group),
            'offer' => $group->isClosed() ? null : $this->offer($group),
            'mine' => $group->quotas->firstWhere('wallet_id', $wallet->id),
            'board' => $board,
            'counts' => $board->countBy('state'),
            'assemblies' => $this->assemblies($group),
            'hasSimulator' => config('banking.simulator') && ! $group->isClosed(),
        ]);
    }
}

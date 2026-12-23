<?php

declare(strict_types=1);

namespace App\Livewire\Consortium;

use App\Domain\Loans\Rate;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Models\Wallet;
use App\Services\Bank\BusinessDate;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

final class Index extends Component
{
    use MovesMoney;

    /**
     * @return list<array<string, mixed>>
     */
    private function quotas(Wallet $wallet, BusinessDate $businessDate): array
    {
        $rows = [];

        foreach (ConsortiumQuota::query()->with(['group', 'installments'])->where('wallet_id', $wallet->id)->latest('id')->get() as $quota) {
            $isLate = ! $quota->group->isClosed() && $quota->installments->contains(fn (ConsortiumInstallment $installment): bool => $installment->isOverdueOn($businessDate->today()));
            $paid = $quota->installments->filter(fn (ConsortiumInstallment $installment): bool => $installment->isPaid())->count();

            $rows[] = [
                'id' => $quota->id,
                'url' => route('consortium.quota', $quota->id),
                'name' => "Cota {$quota->number}, {$quota->group->name}",
                'credit' => Money::label($quota->group->credit_cents),
                'progress' => "{$paid} de {$quota->installments->count()}",
                'nextAssembly' => $quota->group->isClosed() ? null : $quota->group->assemblyDate($quota->group->nextAssembly())->format('d/m/Y'),
                'tone' => match (true) {
                    $isLate => 'error',
                    $quota->isContemplated() => 'ok',
                    $quota->isExcluded() => 'warn',
                    default => 'info',
                },
                'status' => match (true) {
                    $isLate => 'Em atraso',
                    $quota->isContemplated() => 'Contemplada',
                    $quota->isExcluded() => 'Excluída',
                    default => 'Concorrendo',
                },
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function groups(): array
    {
        $rows = [];
        $groups = ConsortiumGroup::query()
            ->withCount(['quotas as free_count' => fn (Builder $query): Builder => $query->whereNull('wallet_id')])
            ->orderByRaw('closed_on is not null')->latest('id')->get();

        foreach ($groups as $group) {
            $plan = $group->isClosed() ? null : $group->planForNewQuota();

            $rows[] = [
                'id' => $group->id,
                'url' => route('consortium.group', $group->id),
                'name' => $group->name,
                'credit' => Money::label($group->credit_cents),
                'months' => $group->months,
                'adminFee' => Rate::percent($group->admin_fee_ppm),
                'reserve' => Rate::percent($group->reserve_ppm),
                'free' => "{$group->getAttribute('free_count')} de {$group->quota_count}",
                'installment' => is_null($plan) ? null : Money::label(array_sum($plan[0])),
                'installmentCount' => is_null($plan) ? 0 : count($plan),
                'status' => match (true) {
                    $group->isClosed() => 'Encerrado',
                    $group->held_assemblies === 0 => 'Em formação',
                    default => "Assembleia {$group->held_assemblies} de {$group->months}",
                },
            ];
        }

        return $rows;
    }

    public function render(BusinessDate $businessDate): View
    {
        return view('livewire.consortium.index', [
            'quotas' => $this->quotas($this->account(), $businessDate),
            'groups' => $this->groups(),
        ]);
    }
}

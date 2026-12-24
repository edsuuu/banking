<?php

declare(strict_types=1);

namespace App\Livewire\Consortium;

use App\Livewire\Concerns\MovesMoney;
use App\Models\ConsortiumGroup;
use App\Services\Bank\BusinessDate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class HoldAssembly extends Component
{
    use MovesMoney;

    #[Locked]
    public int $groupId = 0;

    #[Locked]
    public int $number = 0;

    public function mount(int $group): void
    {
        $this->groupId = $group;
        $this->number = $this->group()->nextAssembly();
    }

    /**
     * Leva o banco inteiro até o dia da assembleia que a tela mostrou. Se ela já aconteceu, só abre a ata.
     */
    public function hold(BusinessDate $businessDate): void
    {
        $this->simulator();
        $this->account();
        $this->limitActions('hold');
        $group = $this->group();

        if ($group->held_assemblies < $this->number) {
            $businessDate->advance(max(0, (int) $businessDate->today()->diffInDays($group->assemblyDate($this->number))));
            Artisan::call('bank:run-day');
        }

        if ($this->group()->held_assemblies < $this->number) {
            $this->addError('hold', 'A assembleia não foi feita, e nada ficou pela metade. No Simulador, avance um dia: o banco tenta de novo.');

            return;
        }

        $this->redirectRoute('consortium.assembly', [$group->id, $this->number], navigate: true);
    }

    private function group(): ConsortiumGroup
    {
        return ConsortiumGroup::query()->findOrFail($this->groupId);
    }

    public function render(): View
    {
        return view('livewire.consortium.hold-assembly', ['date' => $this->group()->assemblyDate($this->number)->format('d/m/Y')]);
    }
}

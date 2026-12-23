<?php

declare(strict_types=1);

namespace App\Livewire\Parameters;

use App\Services\Bank\ParameterList;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Index extends Component
{
    public function render(ParameterList $parameterList): View
    {
        return view('livewire.parameters.index', ['groups' => $parameterList->groups()]);
    }
}

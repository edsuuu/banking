<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Todo componente da operação usa isto. O Livewire não reaplica o middleware da rota no pedido da ação, então o papel é
 * conferido no boot, que roda antes de montar, de mudar propriedade e de qualquer ação, inclusive uma que ainda não existe.
 */
trait ActsAsOperator
{
    public function bootActsAsOperator(): void
    {
        $this->operator();
    }

    /**
     * Lido do banco a cada pedido: quem perdeu o papel com a tela aberta é recusado no clique seguinte.
     */
    protected function operator(): User
    {
        $user = User::query()->find(Auth::id());

        return $user?->isOperator() === true ? $user : abort(404);
    }
}

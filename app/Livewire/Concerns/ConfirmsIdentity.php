<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Services\Bank\RecentConfirmation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

/**
 * Para ação que tira dinheiro ou que muda como a pessoa prova quem é. O middleware da rota não vale no pedido da ação.
 */
trait ConfirmsIdentity
{
    /**
     * Nulo quando a confirmação venceu: a pessoa já foi mandada para a tela de confirmar, e a ação só retorna.
     */
    protected function confirmation(): ?RecentConfirmation
    {
        $confirmation = RecentConfirmation::from(session('auth.password_confirmed_at'));

        if (is_null($confirmation)) {
            Log::channel('banking')->info('[INFO] ação protegida pediu nova confirmação de identidade', ['user_id' => Auth::id(), 'component' => static::class]);
            session()->put('url.intended', Livewire::originalUrl());
            $this->redirectRoute('password.confirm');
        }

        return $confirmation;
    }
}

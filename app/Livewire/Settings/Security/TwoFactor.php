<?php

namespace App\Livewire\Settings\Security;

use App\Livewire\Concerns\ConfirmsIdentity;
use App\Services\Bank\RecentConfirmation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;

class TwoFactor extends Component
{
    use ConfirmsIdentity;

    #[Locked]
    public $showingRecoveryCodes = false;

    public $code;

    public function enable(EnableTwoFactorAuthentication $enable)
    {
        if (is_null($this->confirmation())) {
            return;
        }

        $enable(Auth::user());
    }

    public function confirm(ConfirmTwoFactorAuthentication $confirm)
    {
        if (is_null($this->confirmation())) {
            return;
        }

        $this->validate([
            'code' => 'required|string',
        ]);

        DB::transaction(fn () => $confirm(Auth::user(), $this->code));

        if (Auth::user()->fresh()->two_factor_confirmed_at) {
            $this->showingRecoveryCodes = true;
        } else {
            $this->addError('code', 'O código informado é inválido.');
        }
    }

    public function disable(DisableTwoFactorAuthentication $disable)
    {
        if (is_null($this->confirmation())) {
            return;
        }

        DB::transaction(fn () => $disable(Auth::user()));

        $this->showingRecoveryCodes = false;
        
        $this->dispatch('two-factor-disabled');
    }

    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generate)
    {
        if (is_null($this->confirmation())) {
            return;
        }

        DB::transaction(fn () => $generate(Auth::user()));

        $this->showingRecoveryCodes = true;
    }

    public function close(DisableTwoFactorAuthentication $disable)
    {
        $user = Auth::user()->fresh();

        if ($user->two_factor_secret && ! $user->two_factor_confirmed_at) {
            $disable($user);
        }

        $this->dispatch('close-two-factor-modal');
    }

    /**
     * O QR traz o segredo, e quem tem o segredo confirma a identidade pelo código: só aparece depois de confirmar.
     */
    public function render()
    {
        $user = Auth::user()->fresh();
        $confirmed = $user->two_factor_confirmed_at !== null;

        return view('livewire.settings.security.two-factor', [
            'enabled' => $user->two_factor_secret !== null,
            'confirmed' => $confirmed,
            'isPending' => $user->two_factor_secret !== null && ! $confirmed && ! is_null(RecentConfirmation::from(session('auth.password_confirmed_at'))),
        ]);
    }
}

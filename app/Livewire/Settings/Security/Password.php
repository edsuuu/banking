<?php

declare(strict_types=1);

namespace App\Livewire\Settings\Security;

use App\Domain\Audit\AuditAction;
use App\Livewire\Concerns\ConfirmsIdentity;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Throwable;

class Password extends Component
{
    use ConfirmsIdentity;

    public $password = '';
    public $password_confirmation = '';

    protected function rules()
    {
        return [
            'password' => 'required|string|min:8|confirmed',
        ];
    }

    protected function messages()
    {
        return [
            'password.required' => 'A nova senha é obrigatória.',
            'password.min' => 'A nova senha deve ter no mínimo 8 caracteres.',
            'password.confirmed' => 'A confirmação da nova senha não confere.',
        ];
    }

    protected function validationAttributes()
    {
        return [
            'password' => 'nova senha',
        ];
    }

    public function updatePassword(AuditTrail $trail)
    {
        $this->validate();

        if (is_null($this->confirmation())) {
            return;
        }

        try {
            DB::transaction(function () use ($trail): void {
                Auth::user()->update(['password' => Hash::make($this->password)]);
                $trail->record(AuditAction::PasswordChanged, Auth::user(), Auth::user());
            });

            $this->reset(['password', 'password_confirmation']);
            
            $this->dispatch('password-updated');
            session()->flash('status', 'Sua senha foi atualizada com sucesso!');

        } catch (Throwable $exception) {
            Log::channel('auth')->error('[ERRO] troca de senha falhou', [
                'user_id' => Auth::id(),
                'exception' => $exception,
            ]);
            $this->addError('password', 'Ocorreu um erro ao atualizar sua senha.');
        }
    }

    public function render()
    {
        return view('livewire.settings.security.password');
    }
}

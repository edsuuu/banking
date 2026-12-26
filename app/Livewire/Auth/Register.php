<?php

namespace App\Livewire\Auth;

use App\Domain\Accounts\HolderFormat;
use App\Models\User;
use App\Models\Business;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Register extends Component
{
    public string $name = '';
    public string $email = '';
    public string $document = '';
    public string $phone = '';
    public string $password = '';
    public string $password_confirmation = '';
    public bool $terms = false;

    public function mount()
    {
        $socialUser = $this->socialUser();
        $this->name = $socialUser['name'] ?? '';
        $this->email = $socialUser['email'] ?? '';
    }

    protected function rules()
    {
        $socialUser = $this->socialUser();
        $pendingUserId = is_null($socialUser) ? null : $this->pendingUser($socialUser)->value('id');

        $rules = [
            'name' => ['required', 'string', 'max:255', 'regex:/^[\pL\s]+$/u', 'regex:/^\S+\s+\S+.*$/'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($pendingUserId)],
            'document' => ['required', 'string', str_contains($this->document, '/') ? 'cnpj' : 'cpf', 'formato_cpf_ou_cnpj', Rule::unique('users', 'document')->ignore($pendingUserId)],
            'phone' => ['required', 'string', 'celular_com_ddd', Rule::unique('users', 'phone')->ignore($pendingUserId)],
            'terms' => 'accepted',
        ];

        if (is_null($socialUser)) {
            $rules['password'] = 'required|string|min:8|max:100|confirmed';
        }

        return $rules;
    }

    /**
     * Quem veio do Google, com que e-mail e com que id, só a sessão diz: o navegador muda qualquer propriedade pública.
     *
     * @return array{google_id: string, name: ?string, email: ?string, provider: string}|null
     */
    private function socialUser(): ?array
    {
        return session('social_user');
    }

    /**
     * Só o usuário do e-mail que o Google confirmou, e só enquanto não tem negócio: com negócio, pode ter conta e dinheiro.
     *
     * @param  array{google_id: string, name: ?string, email: ?string, provider: string}  $socialUser
     * @return Builder<User>
     */
    private function pendingUser(array $socialUser): Builder
    {
        return User::query()->where('email', $socialUser['email'])->whereNull('business_id');
    }

    protected function messages()
    {
        return [
            'name.required' => 'O nome é obrigatório.',
            'name.regex' => 'Digite seu nome e sobrenome.',
            'email.required' => 'O e-mail é obrigatório.',
            'email.email' => 'Digite um e-mail válido.',
            'email.unique' => 'Este e-mail já está em uso.',
            'document.required' => 'O CPF ou CNPJ é obrigatório.',
            'document.cpf' => 'O documento informado é inválido.',
            'document.cnpj' => 'O documento informado é inválido.',
            'document.formato_cpf_ou_cnpj' => 'O documento informado é inválido.',
            'document.unique' => 'Este documento já está em uso.',
            'phone.required' => 'O telefone é obrigatório.',
            'phone.celular_com_ddd' => 'O telefone informado é inválido.',
            'phone.unique' => 'Este telefone já está em uso.',
            'password.required' => 'A senha é obrigatória.',
            'password.min' => 'A senha deve ter no mínimo 8 caracteres.',
            'password.confirmed' => 'As senhas não conferem.',
            'terms.accepted' => 'Você precisa aceitar os termos de uso.',
        ];
    }

    protected function validationAttributes()
    {
        return [
            'name' => 'Nome Completo',
            'email' => 'E-mail Corporativo',
            'document' => 'CPF ou CNPJ',
            'phone' => 'Telefone',
            'password' => 'Senha',
            'terms' => 'Termos de Uso',
        ];
    }

    public function register()
    {
        $socialUser = $this->socialUser();

        if (! is_null($socialUser)) {
            $this->email = (string) $socialUser['email'];
        }

        $this->document = HolderFormat::document($this->document);
        $this->phone = HolderFormat::phone($this->phone);
        $this->validate();

        DB::beginTransaction();

        try {
            $plan = Plan::query()->where('slug', 'starter')->first();

            $businessData = [
                'plan_id' => $plan?->id,
                'trading_name' => explode(' ', $this->name)[0] . ' Business',
            ];

            if (str_contains($this->document, '/')) {
                $businessData['tax_id'] = $this->document;
                $businessData['legal_name'] = $this->name;
            }

            $business = Business::query()->create($businessData);

            $userData = [
                'business_id' => $business->id,
                'google_id' => $socialUser['google_id'] ?? null,
                'name' => $this->name,
                'email' => $this->email,
                'document' => $this->document,
                'phone' => $this->phone,
                'terms' => $this->terms,
            ];

            $completed = is_null($socialUser) ? 0 : $this->pendingUser($socialUser)->update($userData);

            if ($completed === 0) {
                $userData['password'] = Hash::make(is_null($socialUser) ? $this->password : Str::random(16));
                User::query()->create($userData);
            }

            $user = User::query()->where('email', $this->email)->sole();

            DB::commit();

            Auth::login($user);

            session()->forget('social_user');

            return redirect()->intended(route('account.index'));

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::channel('auth')->error('Registration Error: ' . $e->getMessage(), [
                'email' => $this->email,
                'exception' => $e,
                'trace' => $e->getTraceAsString()
            ]);

            $this->addError('email', 'Ocorreu um erro ao processar seu cadastro. Por favor, tente novamente.');
        }
    }

    public function render()
    {
        return view('livewire.auth.register', ['isSocial' => ! is_null($this->socialUser())]);
    }
}

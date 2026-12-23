<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Livewire\Concerns\MovesMoney;
use App\Models\User;
use App\Services\Accounts\OpenAccount;
use App\Services\AddressService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

final class Open extends Component
{
    use MovesMoney;

    public string $zipCode = '';

    public string $street = '';

    public string $number = '';

    public string $complement = '';

    public string $neighborhood = '';

    public string $city = '';

    public string $state = '';

    public bool $acceptsTerms = false;

    public bool $zipCodeNotFound = false;

    public function mount(): void
    {
        if (! is_null($this->user()->openWallet())) {
            $this->redirectRoute('account.index');

            return;
        }

        $address = $this->user()->business?->primaryAddress;

        if (is_null($address)) {
            return;
        }

        $this->zipCode = (string) $address->zip_code;
        $this->street = (string) $address->street;
        $this->number = (string) $address->number;
        $this->complement = (string) $address->complement;
        $this->neighborhood = (string) $address->neighborhood;
        $this->city = (string) $address->city;
        $this->state = (string) $address->state;
    }

    public function updatedZipCode(AddressService $addressService): void
    {
        $this->zipCodeNotFound = false;

        if (mb_strlen((string) preg_replace('/\D/', '', $this->zipCode)) !== 8) {
            return;
        }

        $address = $addressService->handle($this->zipCode);

        if ($address === false) {
            $this->zipCodeNotFound = true;

            return;
        }

        $this->street = $address['street'] ?? $this->street;
        $this->neighborhood = $address['neighborhood'] ?? $this->neighborhood;
        $this->city = $address['city'] ?? $this->city;
        $this->state = $address['state'] ?? $this->state;
    }

    public function open(OpenAccount $openAccount): void
    {
        $this->state = mb_strtoupper(mb_trim($this->state));
        $address = $this->validate();

        $this->moveMoney('acceptsTerms', fn () => $openAccount->open($this->user(), [
            'zip_code' => $address['zipCode'],
            'street' => $address['street'],
            'number' => $address['number'],
            'complement' => $address['complement'],
            'neighborhood' => $address['neighborhood'],
            'city' => $address['city'],
            'state' => $address['state'],
        ]));

        session()->flash('status', 'Conta aberta. Agência e número já valem para receber.');
        $this->redirectRoute('account.index');
    }

    /**
     * @return array<string, list<string>>
     */
    protected function rules(): array
    {
        return [
            'zipCode' => ['required', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'street' => ['required', 'string', 'max:255'],
            'number' => ['required', 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:255'],
            'neighborhood' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', 'uf'],
            'acceptsTerms' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'zipCode.regex' => 'Informe o CEP com 8 números, como 01310-100.',
            'state.uf' => 'Informe a sigla do estado, como SP.',
            'acceptsTerms.accepted' => 'Para abrir a conta é preciso aceitar os termos.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'zipCode' => 'CEP',
            'street' => 'rua',
            'number' => 'número',
            'complement' => 'complemento',
            'neighborhood' => 'bairro',
            'city' => 'cidade',
            'state' => 'estado',
        ];
    }

    private function user(): User
    {
        return Auth::user() ?? abort(404);
    }

    public function render(): View
    {
        $user = $this->user();

        return view('livewire.account.open', [
            'holderName' => $user->business?->holderName() ?? $user->name,
            'holderDocument' => $user->business->tax_id ?? $user->document,
            'holderPhone' => $user->phone,
        ]);
    }
}

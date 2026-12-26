<?php

declare(strict_types=1);

namespace App\Livewire\Pix;

use App\Domain\Pix\PixKeyType;
use App\Livewire\Concerns\MovesMoney;
use App\Models\PixKeyRegistration;
use App\Services\Pix\PixKeyService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Keys extends Component
{
    use MovesMoney;

    public string $type = PixKeyType::Random->value;

    public function register(PixKeyService $keys): void
    {
        $wallet = $this->account();
        $this->limitActions('type');
        $type = PixKeyType::tryFrom($this->type);

        if (is_null($type)) {
            $this->addError('type', 'Escolha um tipo de chave.');

            return;
        }

        $registration = $this->moveMoney('type', fn (): PixKeyRegistration => $keys->register($wallet, $type));

        session()->flash('pix-keys', "Chave {$registration->format()} cadastrada.");
    }

    public function remove(PixKeyService $keys, int $id): void
    {
        abort_unless($keys->remove($this->account(), $id), 404);

        session()->flash('pix-keys', 'Chave removida. Quem tentar usar vai ver que ela não existe.');
    }

    public function render(PixKeyService $keys): View
    {
        $wallet = $this->account();

        return view('livewire.pix.keys', [
            'keys' => $keys->registrations($wallet),
            'types' => $keys->typesFor($wallet),
            'maximum' => $keys->maximumFor($wallet),
        ]);
    }
}

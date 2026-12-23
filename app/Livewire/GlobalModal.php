<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

class GlobalModal extends Component
{
    private const array MODALS = [
        'products.category-modal',
        'webhooks.delete',
        'webhooks.form',
        'webhooks.logs',
        'withdrawals.account-form',
        'withdrawals.form',
    ];

    public bool $isOpen = false;

    #[Locked]
    public string $component = '';
    public array $params = [];

    /**
     * O nome vem do navegador, e este modal está em toda tela logada: fora da lista, ele montaria componente de
     * tela que pede confirmação.
     */
    #[On('openModal')]
    public function openModal(string $component, array $params = [])
    {
        abort_unless(in_array($component, self::MODALS, true), 404);

        $this->isOpen = true;
        $this->component = $component;
        $this->params = $params;
    }

    #[On('closeModal')]
    public function closeModal()
    {
        $this->isOpen = false;
        $this->reset(['component', 'params']);
    }

    public function render()
    {
        return view('livewire.global-modal');
    }
}

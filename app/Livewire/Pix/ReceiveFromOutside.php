<?php

declare(strict_types=1);

namespace App\Livewire\Pix;

use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\PixPayment;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixPaymentService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class ReceiveFromOutside extends Component
{
    use MovesMoney;

    public string $payer = '';

    public string $amount = '';

    #[Locked]
    public string $message = '';

    #[Locked]
    public ?int $transactionId = null;

    public function mount(): void
    {
        $this->payer = (string) array_key_first(config('external_bank.holders'));
    }

    public function receive(PixPaymentService $payments, PixDirectoryService $directory): void
    {
        $this->simulator();
        $wallet = $this->account();
        $payer = $directory->external($this->payer);

        if (is_null($payer)) {
            $this->addError('payer', 'Escolha quem envia.');

            return;
        }

        $cents = $this->cents('amount');
        $payment = $this->moveMoney('amount', fn (): PixPayment => $payments->receive($wallet, $payer, $cents, $this->operationKey));

        $this->renewKey();
        $this->reset('amount');
        $this->message = 'Pix de '.Money::label($cents)." recebido de {$payer->name}.";
        $this->transactionId = $payment->ledger_transaction_id;
    }

    public function render(): View
    {
        return view('livewire.pix.receive-from-outside', [
            'payers' => array_map(fn (array $holder): string => $holder['name'], config('external_bank.holders')),
            'institution' => config('pix.external_institution.name'),
        ]);
    }
}

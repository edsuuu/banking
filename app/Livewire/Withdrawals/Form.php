<?php

declare(strict_types=1);

namespace App\Livewire\Withdrawals;

use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\WithdrawalMethod;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

final class Form extends Component
{
    use MovesMoney;

    private const int MINIMUM_CENTS = 5000;

    public string $amount = '';

    public int $withdrawalMethodId = 0;

    public function mount(): void
    {
        $this->withdrawalMethodId = (int) WithdrawalMethod::query()->where('code', 'pix')->where('is_active', true)->value('id');
    }

    public function withdrawEverything(WalletService $walletService): void
    {
        $this->amount = str_replace('.', ',', (new Money($walletService->getAvailableBalance($this->account())))->toDecimal());
    }

    public function submit(WalletService $walletService): void
    {
        $wallet = $this->account();
        $this->limitActions('amount');
        $this->validate(
            ['withdrawalMethodId' => [Rule::in(WithdrawalMethod::query()->where('is_active', true)->pluck('id'))]],
            ['withdrawalMethodId.in' => 'Selecione o método de recebimento.'],
        );
        $cents = $this->cents('amount', self::MINIMUM_CENTS);
        $bankAccount = $wallet->business->activeBankAccount;

        if (is_null($bankAccount)) {
            $this->addError('amount', 'Cadastre uma conta bancária antes de solicitar saque.');

            return;
        }

        $confirmation = $this->confirmation();

        if (is_null($confirmation)) {
            return;
        }

        $this->moveMoney('amount', fn () => $walletService->requestWithdrawal(
            $wallet,
            $cents,
            $this->withdrawalMethodId,
            $bankAccount,
            $this->operationKey,
            $confirmation,
        ));

        $this->dispatch('withdrawal-created');
        $this->close();
    }

    public function close(): void
    {
        $this->dispatch('closeModal');
    }

    public function render(WalletService $walletService): View
    {
        $wallet = $this->account();

        return view('livewire.withdrawals.form', [
            'available' => (new Money($walletService->getAvailableBalance($wallet)))->format(),
            'minimum' => (new Money(self::MINIMUM_CENTS))->format(),
            'bankAccount' => $wallet->business->activeBankAccount,
            'withdrawalMethods' => WithdrawalMethod::query()->where('is_active', true)->get(),
        ]);
    }
}

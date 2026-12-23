<?php

declare(strict_types=1);

namespace App\Livewire\Withdrawals;

use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\WithdrawalRequest;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use MovesMoney;
    use WithPagination;

    #[On('withdrawal-created')]
    #[On('account-updated')]
    public function refreshData(): void {}

    public function openForm(): void
    {
        if (is_null($this->confirmation())) {
            return;
        }

        $this->dispatch('openModal', 'withdrawals.form');
    }

    public function openBankAccountForm(): void
    {
        $this->dispatch('openModal', 'withdrawals.account-form');
    }

    public function cancel(int $withdrawalId, WalletService $walletService): void
    {
        $withdrawal = $this->withdrawal($withdrawalId);

        $this->moveMoney('withdrawal', fn () => $walletService->cancelWithdrawal($withdrawal, 'Cancelado por você'));
    }

    public function settle(int $withdrawalId, WalletService $walletService): void
    {
        $this->simulator();
        $withdrawal = $this->withdrawal($withdrawalId);

        $this->moveMoney('withdrawal', fn () => $walletService->processWithdrawal($withdrawal));
    }

    public function reject(int $withdrawalId, WalletService $walletService): void
    {
        $this->simulator();
        $withdrawal = $this->withdrawal($withdrawalId);

        $this->moveMoney('withdrawal', fn () => $walletService->rejectWithdrawal($withdrawal, 'Recusado pelo banco de destino'));
    }

    /**
     * @throws ValidationException
     */
    private function withdrawal(int $withdrawalId): WithdrawalRequest
    {
        $withdrawal = $this->account()->withdrawalRequests()->findOrFail($withdrawalId);

        if (! $withdrawal->isPending()) {
            throw ValidationException::withMessages(['withdrawal' => 'Esse saque já terminou e não muda mais.']);
        }

        return $withdrawal;
    }

    public function render(WalletService $walletService): View
    {
        $wallet = $this->account();

        return view('livewire.withdrawals.index', [
            'activeBankAccount' => $wallet->business->activeBankAccount,
            'availableCents' => $walletService->getAvailableBalance($wallet),
            'available' => Money::label($walletService->getAvailableBalance($wallet)),
            'held' => Money::label($walletService->getHeldBalance($wallet)),
            'withdrawals' => $walletService->getWithdrawalHistory($wallet),
            'hasSimulator' => (bool) config('banking.simulator'),
        ]);
    }
}

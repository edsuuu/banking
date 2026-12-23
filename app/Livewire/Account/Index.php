<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class Index extends Component
{
    use MovesMoney;

    #[On('balance-changed')]
    public function refreshBalance(): void {}

    public function render(WalletService $walletService): View
    {
        $wallet = $this->account();

        return view('livewire.account.index', [
            'wallet' => $wallet,
            'holderName' => $wallet->business->holderName(),
            'available' => (new Money($walletService->getAvailableBalance($wallet)))->format(),
            'held' => (new Money($walletService->getHeldBalance($wallet)))->format(),
            'pending' => (new Money($walletService->getPendingBalance($wallet)))->format(),
            'entries' => $walletService->getTransactionHistory($wallet, perPage: 5)->items(),
        ]);
    }
}

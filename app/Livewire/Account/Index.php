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
            'availableCents' => $walletService->getAvailableBalance($wallet),
            'available' => Money::label($walletService->getAvailableBalance($wallet)),
            'held' => Money::label($walletService->getHeldBalance($wallet)),
            'pending' => Money::label($walletService->getPendingBalance($wallet)),
            'entries' => $walletService->getTransactionHistory($wallet, perPage: 6)->items(),
        ]);
    }
}

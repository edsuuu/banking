<?php

declare(strict_types=1);

namespace App\Livewire\Statement;

use App\Livewire\Concerns\MovesMoney;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use MovesMoney;
    use WithPagination;

    public function render(WalletService $walletService): View
    {
        $wallet = $this->account();

        return view('livewire.statement.index', [
            'wallet' => $wallet,
            'entries' => $walletService->getTransactionHistory($wallet, perPage: 20),
        ]);
    }
}

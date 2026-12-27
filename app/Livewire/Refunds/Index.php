<?php

declare(strict_types=1);

namespace App\Livewire\Refunds;

use App\Livewire\Concerns\MovesMoney;
use App\Services\Wallet\Queries\RefundHistoryService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Index extends Component
{
    use MovesMoney;

    public function render(RefundHistoryService $history): View
    {
        return view('livewire.refunds.index', ['rows' => $history->rows($this->account()), 'days' => RefundHistoryService::DAYS]);
    }
}

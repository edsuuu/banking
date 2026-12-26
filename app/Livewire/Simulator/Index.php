<?php

declare(strict_types=1);

namespace App\Livewire\Simulator;

use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Services\Bank\BusinessDate;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Component;

final class Index extends Component
{
    use MovesMoney;

    public string $amount = '';

    public string $days = '1';

    public function deposit(WalletService $walletService): void
    {
        $this->simulator();
        $wallet = $this->account();
        $cents = $this->cents('amount');

        $this->moveMoney('amount', fn () => $walletService->deposit($wallet, $cents, $this->operationKey, 'Depósito pelo simulador'));

        $this->renewKey();
        $this->reset('amount');
        $this->announce('Depósito de '.(new Money($cents))->format().' creditado.');
    }

    public function advanceDays(BusinessDate $businessDate): void
    {
        $this->simulator();
        $this->account();
        $this->validate(['days' => ['required', 'integer', 'between:1,'.config('banking.simulator_max_days')]]);

        $businessDate->advance((int) $this->days);

        if (Artisan::call('bank:run-day') !== 0) {
            $this->addError('days', 'A rotina do dia parou no meio. Avance mais um dia: ela retoma de onde parou.');

            return;
        }

        $this->announce('Hoje, no banco, é '.$businessDate->today()->format('d/m/Y').'.');
    }

    private function announce(string $message): void
    {
        session()->flash('simulator', $message);
        $this->dispatch('balance-changed');
    }

    public function render(BusinessDate $businessDate): View
    {
        $today = $businessDate->today();

        return view('livewire.simulator.index', [
            'today' => $today->format('d/m/Y'),
            'day' => $today->format('d'),
            'month' => $today->translatedFormat('M Y'),
            'maxDays' => config('banking.simulator_max_days'),
        ]);
    }
}

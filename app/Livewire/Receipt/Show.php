<?php

declare(strict_types=1);

namespace App\Livewire\Receipt;

use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Services\Wallet\Queries\ReceiptService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Show extends Component
{
    use MovesMoney;

    #[Locked]
    public int $transactionId = 0;

    public function mount(string|int $transaction): void
    {
        $this->transactionId = (int) $transaction;
    }

    /**
     * O valor de cada parte só ajuda quando ela não é a única do lado.
     *
     * @param  list<array{name: string, detail: string, cents: int}>  $parties
     * @return list<array{name: string, detail: string, amount: string|null}>
     */
    private function withAmounts(array $parties): array
    {
        return array_map(fn (array $party): array => [
            'name' => $party['name'],
            'detail' => $party['detail'],
            'amount' => count($parties) > 1 ? Money::label($party['cents']) : null,
        ], $parties);
    }

    public function render(ReceiptService $receiptService): View
    {
        $entry = $receiptService->find($this->account(), $this->transactionId) ?? abort(404);
        $transaction = $entry->transaction;
        $parties = $receiptService->parties($transaction);

        return view('livewire.receipt.show', [
            'transaction' => $transaction,
            'title' => $transaction->type->label ?? $entry->memo,
            'memo' => $entry->memo,
            'amount' => Money::label(abs($entry->amount_cents)),
            'isCredit' => $entry->isCredit(),
            'from' => $this->withAmounts($parties['from']),
            'to' => $this->withAmounts($parties['to']),
            'businessDate' => $transaction->business_date->format('d/m/Y'),
            'registeredAt' => $transaction->created_at->format('d/m/Y \à\s H:i:s'),
            'reversedIdentifier' => $transaction->reverses?->identifier(),
        ]);
    }
}

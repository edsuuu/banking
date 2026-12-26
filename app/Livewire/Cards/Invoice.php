<?php

declare(strict_types=1);

namespace App\Livewire\Cards;

use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\CardInvoice;
use App\Models\CardInvoiceItem;
use App\Services\Cards\CardInvoiceService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Invoice extends Component
{
    use MovesMoney;
    use PresentsInvoices;

    #[Locked]
    public int $invoiceId = 0;

    #[Locked]
    public bool $wasJustPaid = false;

    public function mount(string|int $invoice): void
    {
        $this->invoiceId = (int) $invoice;
    }

    public function pay(CardInvoiceService $invoices): void
    {
        $confirmation = $this->confirmation();

        if (is_null($confirmation)) {
            return;
        }

        $invoice = $this->invoice();
        $this->limitActions('payment');
        $this->moveMoney('payment', fn () => $invoices->pay($invoice, $confirmation));

        $this->wasJustPaid = true;
    }

    private function invoice(): CardInvoice
    {
        return CardInvoice::query()->whereRelation('card', 'wallet_id', $this->account()->id)->with(['items', 'card'])->findOrFail($this->invoiceId);
    }

    public function render(): View
    {
        $invoice = $this->invoice();

        return view('livewire.cards.invoice', [
            'invoice' => $this->invoiceRow($invoice, (int) $invoice->items->sum('amount_cents')),
            'last4' => $invoice->card->last4,
            'receiptId' => $invoice->paid_transaction_id,
            'charges' => Money::label((int) $invoice->items->where('amount_cents', '>', 0)->sum('amount_cents')),
            'credits' => $this->signed((int) $invoice->items->where('amount_cents', '<', 0)->sum('amount_cents')),
            'items' => $invoice->items->map(fn (CardInvoiceItem $item): array => [
                'id' => $item->id,
                'date' => $item->posted_on->format('d/m/Y'),
                'description' => $item->description,
                'amount' => ($item->amount_cents < 0 ? '− ' : '').Money::digits(abs($item->amount_cents)),
                'isCredit' => $item->amount_cents < 0,
            ])->all(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Livewire\Cards;

use App\Domain\Cards\InvoiceStatus;
use App\Domain\Money;
use App\Models\CardInvoice;

trait PresentsInvoices
{
    /**
     * @return array<string, mixed>
     */
    private function invoiceRow(CardInvoice $invoice, int $totalCents): array
    {
        return [
            'id' => $invoice->id,
            'month' => $invoice->month(),
            'closesOn' => $invoice->closes_on->format('d/m/Y'),
            'dueOn' => $invoice->due_on->format('d/m/Y'),
            'total' => $this->signed($totalCents),
            'status' => $invoice->status->label(),
            'tone' => match ($invoice->status) {
                InvoiceStatus::Overdue => 'error',
                InvoiceStatus::Closed => 'warn',
                InvoiceStatus::Paid => 'ok',
                InvoiceStatus::Open, InvoiceStatus::Scheduled => 'info',
            },
            'isOpen' => $invoice->status === InvoiceStatus::Open,
            'isPaid' => $invoice->status === InvoiceStatus::Paid,
            'isPayable' => $invoice->status->isPayable(),
            'isOverdue' => $invoice->status === InvoiceStatus::Overdue,
        ];
    }

    private function signed(int $cents): string
    {
        return ($cents < 0 ? '− ' : '').Money::label(abs($cents));
    }
}

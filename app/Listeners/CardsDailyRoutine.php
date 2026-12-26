<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Cards\InvoiceStatus;
use App\Domain\Cards\PurchaseStatus;
use App\Events\BusinessDayStarted;
use App\Exceptions\Wallet\WalletException;
use App\Models\CardInvoice;
use App\Models\CardPurchase;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use Illuminate\Support\Facades\Log;

final readonly class CardsDailyRoutine
{
    public function __construct(private CardPurchaseService $purchases, private CardInvoiceService $invoices) {}

    /**
     * Repetir no mesmo dia não repete efeito: cada passo só acha o que ainda não mudou de estado.
     */
    public function handle(BusinessDayStarted $event): void
    {
        foreach (CardInvoice::query()->where('status', InvoiceStatus::Closed)->where('due_on', '<', $event->date)->lazyById() as $invoice) {
            $this->invoices->markOverdue($invoice);
        }

        foreach (CardInvoice::query()->where('status', InvoiceStatus::Open)->where('closes_on', '<=', $event->date)->lazyById() as $invoice) {
            $this->invoices->close($invoice);
        }

        $forgotten = CardPurchase::query()
            ->where('status', PurchaseStatus::Authorized)
            ->where('authorized_on', '<', $event->date->subDays(config('cards.authorization_days')))
            ->lazyById();

        foreach ($forgotten as $purchase) {
            $this->expire($purchase);
        }
    }

    private function expire(CardPurchase $purchase): void
    {
        try {
            $this->purchases->expire($purchase);
        } catch (WalletException $exception) {
            Log::channel('cards')->info('[INFO] autorização não venceu porque já tinha mudado de estado', ['card_purchase_id' => $purchase->id, 'message' => $exception->getMessage()]);
        }
    }
}

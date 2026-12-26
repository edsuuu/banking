<?php

declare(strict_types=1);

namespace Tests\Feature\Cards;

use App\Models\Card;
use App\Models\CardInvoice;
use App\Models\CardInvoiceItem;
use App\Models\CardPurchase;
use App\Models\CardRefund;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardRefundService;
use App\Services\Cards\CardService;
use Illuminate\Support\Str;
use Tests\Feature\Loans\WithLoans;

trait WithCards
{
    use WithLoans;

    protected function cardOf(User $user): Card
    {
        return app(CardService::class)->order($this->walletOf($user), $user);
    }

    protected function authorizePurchase(Card $card, int $cents, int $installments = 1, ?string $key = null): CardPurchase
    {
        return app(CardPurchaseService::class)->authorize($card, 'Mercado da Vila', $cents, $installments, $key ?? (string) Str::uuid());
    }

    protected function buy(Card $card, int $cents, int $installments = 1): CardPurchase
    {
        return app(CardPurchaseService::class)->capture($this->authorizePurchase($card, $cents, $installments));
    }

    protected function refundPurchase(CardPurchase $purchase, int $cents, ?string $key = null): CardRefund
    {
        return app(CardRefundService::class)->refund($purchase, $cents, $key ?? (string) Str::uuid());
    }

    protected function invoice(Card $card, int $number): CardInvoice
    {
        return CardInvoice::query()->where('card_id', $card->id)->where('number', $number)->sole();
    }

    /**
     * @return array<int, list<int>> as linhas de cada fatura, na ordem em que entraram
     */
    protected function invoiceLines(Card $card): array
    {
        return CardInvoice::query()->where('card_id', $card->id)->with('items')->orderBy('number')->get()
            ->mapWithKeys(fn (CardInvoice $invoice): array => [$invoice->number => array_values($invoice->items->map(fn (CardInvoiceItem $item): int => $item->amount_cents)->all())])
            ->all();
    }

    protected function used(Card $card): int
    {
        return Card::query()->findOrFail($card->id)->used_cents;
    }

    protected function receivable(Card $card): int
    {
        return (int) LedgerAccount::query()->where('code', $card->ledgerCode())->value('balance_cents');
    }
}

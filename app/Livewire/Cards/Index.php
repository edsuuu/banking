<?php

declare(strict_types=1);

namespace App\Livewire\Cards;

use App\Domain\Cards\CardStatus;
use App\Domain\Cards\DisputeStatus;
use App\Domain\Cards\InvoiceItemKind;
use App\Domain\Cards\InvoiceStatus;
use App\Domain\Cards\PurchaseStatus;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\Card;
use App\Models\CardInvoice;
use App\Models\CardPurchase;
use App\Models\User;
use App\Services\Bank\BusinessDate;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardRefundService;
use App\Services\Cards\CardService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Index extends Component
{
    use MovesMoney;
    use PresentsInvoices;

    private const int PURCHASES_SHOWN = 30;

    #[Locked]
    public string $done = '';

    #[Locked]
    public ?int $receiptId = null;

    #[Locked]
    public string $storeMessage = '';

    #[Locked]
    public bool $wasDeclined = false;

    public string $merchant = '';

    public string $amount = '';

    public string $installments = '1';

    public string $refundPurchaseId = '';

    public string $refundAmount = '';

    public function order(CardService $cards): void
    {
        $wallet = $this->account();
        $this->limitActions('card');

        $card = $this->moveMoney('card', fn (): Card => $cards->order($wallet, $this->holder()));

        $this->announce("Seu cartão final {$card->last4} está pronto para usar.");
    }

    public function block(CardService $cards): void
    {
        $card = $this->card();
        $this->moveMoney('card', fn () => $cards->block($card, $this->holder()));

        $this->announce('Cartão bloqueado. Nenhuma compra nova passa até você desbloquear.');
    }

    public function unblock(CardService $cards): void
    {
        $confirmation = $this->confirmation();

        if (is_null($confirmation)) {
            return;
        }

        $card = $this->card();
        $this->limitActions('card');
        $this->moveMoney('card', fn () => $cards->unblock($card, $this->holder(), $confirmation));

        $this->announce('Cartão desbloqueado. Ele já pode comprar.');
    }

    public function receiveCredit(CardInvoiceService $invoices): void
    {
        $card = $this->card();
        $this->limitActions('credit');

        $transaction = $this->moveMoney('credit', fn () => $invoices->receiveCredit($card, $this->operationKey));

        $this->renewKey();
        $this->announce(Money::label((int) $transaction->entries()->max('amount_cents')).' na sua conta.', $transaction->id);
    }

    public function cancelPurchase(int $purchaseId, CardPurchaseService $purchases): void
    {
        $purchase = $this->purchase($purchaseId);
        $this->limitActions("cancellation.{$purchaseId}");
        $this->moveMoney("cancellation.{$purchaseId}", fn (): CardPurchase => $purchases->cancel($purchase, $this->holder()));

        $this->announce("Compra em {$purchase->merchant_name} cancelada. Voltou para o limite: ".Money::label($purchase->amount_cents).'.');
    }

    public function authorizePurchase(CardPurchaseService $purchases): void
    {
        $this->simulator();
        $card = $this->card();
        $this->merchant = mb_trim($this->merchant);
        $this->validate([
            'merchant' => ['required', 'string', 'max:60', 'not_regex:/\d(?:[ .\/-]?\d){10,}/'],
            'installments' => ['required', 'integer', 'between:1,'.config('cards.maximum_installments')],
        ], ['merchant.not_regex' => 'Escreva o nome da loja, sem número de cartão ou documento.'], ['merchant' => 'loja', 'installments' => 'parcelas']);
        $cents = $this->cents('amount');

        $purchase = $this->moveMoney('amount', fn (): CardPurchase => $purchases->authorize($card, $this->merchant, $cents, (int) $this->installments, $this->operationKey));

        $this->renewKey();
        $this->reset('merchant', 'amount', 'installments');
        $this->tellStore(is_null($purchase->decline_reason)
            ? 'Compra autorizada: '.Money::label($cents)." em {$purchase->merchant_name}. Falta a loja confirmar."
            : "Compra recusada. {$purchase->decline_reason->label()}.", ! is_null($purchase->decline_reason));
    }

    public function capture(int $purchaseId, CardPurchaseService $purchases): void
    {
        $this->simulator();
        $purchase = $this->purchase($purchaseId);
        $this->moveMoney('store', fn () => $purchases->capture($purchase));

        $this->tellStore("Compra confirmada. {$purchase->merchant_name} já está na fatura.");
    }

    public function cancel(int $purchaseId, CardPurchaseService $purchases): void
    {
        $this->simulator();
        $purchase = $this->purchase($purchaseId);
        $this->moveMoney('store', fn () => $purchases->cancel($purchase));

        $this->tellStore('Compra cancelada. O limite voltou e a fatura não muda.');
    }

    public function refund(CardRefundService $refunds): void
    {
        $this->simulator();
        $this->validate(['refundPurchaseId' => ['required', 'integer']], attributes: ['refundPurchaseId' => 'compra']);
        $purchase = $this->purchase((int) $this->refundPurchaseId);
        $cents = $this->cents('refundAmount');

        $this->moveMoney('refundAmount', fn () => $refunds->refund($purchase, $cents, $this->operationKey));

        $this->renewKey();
        $this->reset('refundPurchaseId', 'refundAmount');
        $this->tellStore('Estorno de '.Money::label($cents)." feito na compra em {$purchase->merchant_name}.");
    }

    private function announce(string $message, ?int $receiptId = null): void
    {
        [$this->done, $this->receiptId, $this->storeMessage] = [$message, $receiptId, ''];
    }

    private function tellStore(string $message, bool $wasDeclined = false): void
    {
        [$this->storeMessage, $this->wasDeclined, $this->done] = [$message, $wasDeclined, ''];
    }

    private function holder(): User
    {
        return Auth::user() ?? abort(404);
    }

    private function card(): Card
    {
        return Card::query()->where('wallet_id', $this->account()->id)->firstOrFail();
    }

    private function purchase(int $purchaseId): CardPurchase
    {
        return $this->card()->purchases()->findOrFail($purchaseId);
    }

    /**
     * @return array<string, mixed>
     */
    private function purchaseRow(CardPurchase $purchase): array
    {
        $refundedCents = (int) $purchase->getAttribute('refunded_cents');
        $dispute = $purchase->dispute;
        $isDisputed = ! is_null($dispute) && $dispute->status !== DisputeStatus::Lost;

        return [
            'id' => $purchase->id,
            'date' => $purchase->authorized_on->format('d/m/Y'),
            'merchant' => $purchase->merchant_name,
            'installments' => $purchase->installments > 1 ? "em {$purchase->installments} vezes" : 'à vista',
            'amount' => Money::digits($purchase->amount_cents),
            'status' => match (true) {
                ! is_null($purchase->decline_reason) => 'Recusada: '.mb_strtolower($purchase->decline_reason->label()),
                $isDisputed => $dispute->status === DisputeStatus::Open ? 'Em contestação' : 'Contestação aceita',
                $refundedCents > 0 => $purchase->refundableCents() === 0 ? 'Estornada' : 'Estornada em parte',
                default => $purchase->status->label(),
            },
            'tone' => match ($purchase->status) {
                PurchaseStatus::Authorized => 'warn',
                PurchaseStatus::Captured => $isDisputed || $refundedCents > 0 ? 'info' : 'ok',
                PurchaseStatus::Declined => 'error',
                PurchaseStatus::Cancelled, PurchaseStatus::Expired => 'info',
            },
            'isCancellable' => $purchase->status === PurchaseStatus::Authorized,
            'refunded' => $refundedCents > 0 ? Money::label($refundedCents) : null,
            'disputed' => $isDisputed ? Money::label($dispute->amount_cents) : null,
            'disputeLabel' => match (true) {
                ! is_null($dispute) => 'Ver a contestação',
                $purchase->refundableCents() > 0 => 'Contestar',
                default => null,
            },
        ];
    }

    /**
     * Primeiro o que falta pagar, depois a aberta e as futuras com valor; as pagas no fim, da mais nova para a mais velha,
     * com o valor que foi cobrado.
     *
     * @return list<array<string, mixed>>
     */
    private function invoiceRows(Card $card): array
    {
        return array_values($card->invoices()->withSum(['items as billed_cents' => fn (Builder $items) => $items->where('kind', '!=', InvoiceItemKind::Payment)], 'amount_cents')->get()
            ->reject(fn (CardInvoice $invoice): bool => $invoice->status === InvoiceStatus::Scheduled && (int) $invoice->getAttribute('billed_cents') === 0)
            ->sortBy(fn (CardInvoice $invoice): int => $invoice->status === InvoiceStatus::Paid ? 1_000_000 - $invoice->number : $invoice->number)
            ->map(fn (CardInvoice $invoice): array => $this->invoiceRow($invoice, (int) $invoice->getAttribute('billed_cents')))
            ->all());
    }

    /**
     * @param  Collection<int, CardPurchase>  $purchases
     * @return array<string, mixed>
     */
    private function store(Card $card, Collection $purchases): array
    {
        return [
            'waiting' => $purchases->where('status', PurchaseStatus::Authorized)->map($this->purchaseRow(...))->values()->all(),
            'refundable' => $purchases->filter(fn (CardPurchase $purchase): bool => $purchase->refundableCents() > 0)
                ->mapWithKeys(fn (CardPurchase $purchase): array => [$purchase->id => "{$purchase->merchant_name}, ".Money::label($purchase->refundableCents())])->all(),
            'maxInstallments' => config('cards.maximum_installments'),
            'isBlocked' => $card->status === CardStatus::Blocked,
        ];
    }

    public function render(BusinessDate $businessDate): View
    {
        $card = Card::query()->where('wallet_id', $this->account()->id)->first();

        if (is_null($card)) {
            return view('livewire.cards.order', [
                'limit' => Money::label(config('cards.limit_cents')),
                'closingDay' => config('cards.closing_day'),
                'dueDays' => config('cards.due_days'),
            ]);
        }

        // ponytail: só as últimas compras, sem página. Se alguém precisar das antigas, usar WithPagination como o extrato.
        $purchases = $card->purchases()->with('dispute')->withSum('refunds as refunded_cents', 'amount_cents')->latest('id')->limit(self::PURCHASES_SHOWN)->get();
        $invoices = $this->invoiceRows($card);
        $balance = $card->balanceCents();
        $contested = $card->contestedCents();
        $heldCredit = max(0, min($balance, $contested));

        return view('livewire.cards.index', [
            'holderName' => $this->holder()->name,
            'last4' => $card->last4,
            'isBlocked' => $card->status === CardStatus::Blocked,
            'limit' => Money::label($card->limit_cents),
            'used' => Money::label(max(0, $card->used_cents)),
            'available' => Money::label($card->limit_cents - $card->used_cents),
            'usedPercent' => min(100, max(0, intdiv($card->used_cents * 100, max(1, $card->limit_cents)))),
            'contestedLimit' => $contested > $heldCredit ? Money::label($contested - $heldCredit) : null,
            'credit' => $balance > $contested ? Money::label($balance - $contested) : null,
            'heldCredit' => $heldCredit > 0 ? Money::label($heldCredit) : null,
            'openInvoice' => collect($invoices)->firstWhere('isOpen', true),
            'toPay' => array_filter($invoices, fn (array $invoice): bool => $invoice['isPayable']),
            'invoiceLists' => array_filter([
                'Faturas' => array_values(array_filter($invoices, fn (array $invoice): bool => ! $invoice['isPaid'])),
                'Faturas passadas' => array_values(array_filter($invoices, fn (array $invoice): bool => $invoice['isPaid'])),
            ]),
            'purchases' => $purchases->map($this->purchaseRow(...))->all(),
            'purchasesShown' => self::PURCHASES_SHOWN,
            'store' => config('banking.simulator') ? $this->store($card, $purchases) : null,
        ]);
    }
}

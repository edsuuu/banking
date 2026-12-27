<?php

declare(strict_types=1);

namespace App\Services\Cards;

use App\Domain\Cards\DisputeStatus;
use App\Domain\Cards\InvoiceItemKind;
use App\Domain\Cards\PurchaseStatus;
use App\Domain\Ledger\Posting;
use App\Domain\Money;
use App\Exceptions\Cards\CardException;
use App\Exceptions\Wallet\WalletException;
use App\Models\Card;
use App\Models\CardDispute;
use App\Models\CardInvoiceItem;
use App\Models\CardPurchase;
use App\Models\CardRefund;
use App\Models\LedgerTransaction;
use App\Services\Bank\BusinessDate;
use App\Services\Ledger\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class CardRefundService
{
    public function __construct(private LedgerService $ledger, private BusinessDate $businessDate) {}

    /**
     * O UPDATE vem depois do lançamento e só quando ele é novo: antes, o estorno repetido somaria de novo em returned_cents.
     *
     * @throws WalletException
     */
    public function refund(CardPurchase $purchase, int $cents, string $operationKey): CardRefund
    {
        return DB::transaction(function () use ($purchase, $cents, $operationKey): CardRefund {
            $card = Card::lock($purchase->card_id);
            $purchase = $purchase->refresh();

            if ($purchase->status !== PurchaseStatus::Captured) {
                throw new CardException('Só dá para estornar compra confirmada. '.$purchase->status->explanation());
            }

            $memo = "Estorno da compra em {$purchase->merchant_name}";
            $transaction = $this->ledger->post("card-refund:{$purchase->id}:{$operationKey}", 'card_refund', (new Posting)
                ->debit('settlement', $cents, $memo)
                ->credit($card->ledgerCode(), $cents, $memo), reversesId: $purchase->capture_transaction_id);

            if (! $transaction->wasRecentlyCreated) {
                return CardRefund::query()->where('ledger_transaction_id', $transaction->id)->sole();
            }

            $this->countAsReturned($purchase, $cents);
            Card::query()->whereKey($card->id)->decrement('used_cents', $cents);
            $this->writeItems($card, $purchase, $cents, $transaction);
            $refund = CardRefund::query()->create(['card_purchase_id' => $purchase->id, 'amount_cents' => $cents, 'ledger_transaction_id' => $transaction->id]);
            DB::afterCommit(fn () => Log::channel('cards')->info('[INFO] compra no cartão estornada', ['card_refund_id' => $refund->id, 'card_purchase_id' => $purchase->id, 'card_id' => $card->id, 'amount_cents' => $cents]));

            return $refund;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @throws CardException
     */
    private function countAsReturned(CardPurchase $purchase, int $cents): void
    {
        $updated = CardPurchase::query()
            ->whereKey($purchase->id)
            ->whereRaw('returned_cents + ? <= amount_cents', [$cents])
            ->increment('returned_cents', $cents);

        if ($updated === 1) {
            return;
        }

        throw new CardException('Estorno não feito. '.match (true) {
            $purchase->refundableCents() > 0 => 'O valor passa do que falta estornar. Resta '.Money::label($purchase->refundableCents()).'.',
            CardDispute::query()->where('card_purchase_id', $purchase->id)->where('status', '!=', DisputeStatus::Lost)->exists() => 'O que restava desta compra está em contestação ou já voltou por ela.',
            default => 'Esta compra já foi estornada inteira.',
        });
    }

    /**
     * Parcela que ainda não foi cobrada perde o valor na própria fatura. A de fatura já fechada não muda: vira um
     * crédito só, na fatura aberta. Só os estornos anteriores contam: a contestação não mexe nas parcelas.
     */
    private function writeItems(Card $card, CardPurchase $purchase, int $cents, LedgerTransaction $transaction): void
    {
        $installments = CardInvoiceItem::query()->with('invoice')
            ->where('card_purchase_id', $purchase->id)
            ->where('kind', InvoiceItemKind::Installment)
            ->get()
            ->keyBy('installment_number');
        $common = ['card_purchase_id' => $purchase->id, 'ledger_transaction_id' => $transaction->id, 'posted_on' => $this->businessDate->today()];
        $refundedCents = (int) CardRefund::query()->where('card_purchase_id', $purchase->id)->sum('amount_cents');
        $credit = 0;

        foreach ($purchase->plan()->refund($refundedCents, $cents) as $number => $part) {
            $invoice = $installments[$number]->invoice;

            if (! $invoice->status->takesItems()) {
                $credit += $part;

                continue;
            }

            $invoice->items()->create([
                ...$common,
                'installment_number' => $number,
                'kind' => InvoiceItemKind::Refund,
                'amount_cents' => -$part,
                'description' => "Estorno de {$purchase->merchant_name}".($purchase->installments > 1 ? ", parcela {$number} de {$purchase->installments}" : ''),
            ]);
        }

        if ($credit > 0) {
            $card->openInvoice()->items()->create([
                ...$common,
                'kind' => InvoiceItemKind::RefundCredit,
                'amount_cents' => -$credit,
                'description' => "Crédito do estorno de {$purchase->merchant_name}, de fatura já fechada",
            ]);
        }
    }
}

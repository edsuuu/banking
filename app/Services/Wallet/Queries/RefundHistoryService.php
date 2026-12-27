<?php

declare(strict_types=1);

namespace App\Services\Wallet\Queries;

use App\Domain\Cards\DisputeStatus;
use App\Domain\Cards\PurchaseStatus;
use App\Domain\Money;
use App\Domain\Pix\MedStatus;
use App\Models\CardDispute;
use App\Models\CardInvoiceItem;
use App\Models\CardPurchase;
use App\Models\CardRefund;
use App\Models\PixMedCase;
use App\Models\PixRefund;
use App\Models\Wallet;
use App\Services\Bank\BusinessDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Tudo o que voltou ou pode voltar para uma pessoa, lido de onde já está gravado.
 *
 * @phpstan-type RefundRow array{date: CarbonInterface, what: string, who: string, amount: string, status: string, tone: string, deadline: string, url: string|null}
 */
final readonly class RefundHistoryService
{
    public const int DAYS = 90;

    public function __construct(private BusinessDate $businessDate) {}

    /**
     * Da mais nova para a mais velha.
     *
     * ponytail: sem página, porque são só 90 dias. Se uma loja passar a receber centenas de devoluções, paginar.
     *
     * @return list<RefundRow>
     */
    public function rows(Wallet $wallet): array
    {
        $since = $this->businessDate->today()->subDays(self::DAYS);

        return array_values(collect([
            ...$this->pixRefunds($wallet, $since),
            ...$this->contestedPix($wallet, $since),
            ...$this->cancelledPurchases($wallet, $since),
            ...$this->cardRefunds($wallet, $since),
            ...$this->cardDisputes($wallet, $since),
        ])->sortByDesc(fn (array $row): string => $row['date']->toDateString())->all());
    }

    /**
     * A devolução que saiu de uma contestação aparece na linha dela: em duas linhas, o mesmo dinheiro pareceria o dobro.
     *
     * @return array<int, RefundRow>
     */
    private function pixRefunds(Wallet $wallet, CarbonImmutable $since): array
    {
        return PixRefund::query()
            ->with(['payment', 'transaction'])
            ->whereRelation('payment', 'payer_wallet_id', $wallet->id)
            ->whereRelation('transaction', 'business_date', '>=', $since->toDateString())
            ->whereNotIn('id', PixMedCase::query()->where('payer_wallet_id', $wallet->id)->whereNotNull('pix_refund_id')->select('pix_refund_id'))
            ->get()
            ->map(fn (PixRefund $refund): array => [
                'date' => $refund->transaction->business_date,
                'what' => 'Pix devolvido a você',
                'who' => $refund->payment->receiver_name,
                'amount' => Money::label($refund->amount_cents),
                'status' => 'Concluído',
                'tone' => 'ok',
                'deadline' => 'Já está na conta',
                'url' => route('receipt.show', $refund->ledger_transaction_id),
            ])->all();
    }

    /**
     * @return array<int, RefundRow>
     */
    private function contestedPix(Wallet $wallet, CarbonImmutable $since): array
    {
        return PixMedCase::query()
            ->with('payment')
            ->where('payer_wallet_id', $wallet->id)
            ->where('created_at', '>=', $since)
            ->get()
            ->map(fn (PixMedCase $case): array => [
                'date' => $case->created_at,
                'what' => 'Pix contestado por golpe',
                'who' => $case->payment->receiver_name,
                'amount' => Money::label($case->refunded_cents > 0 ? $case->refunded_cents : $case->requested_cents),
                'status' => $case->status->label(),
                'tone' => match ($case->status) {
                    MedStatus::Analysing => 'warn',
                    MedStatus::Refunded, MedStatus::PartiallyRefunded => 'ok',
                    MedStatus::NoBalance, MedStatus::Rejected => 'error',
                    MedStatus::Cancelled, MedStatus::Expired => 'info',
                },
                'deadline' => $this->deadline($case->status === MedStatus::Analysing, $case->analysis_due_on, $case->decided_at),
                'url' => route('pix.contest', $case->pix_payment_id),
            ])->all();
    }

    /**
     * @return array<int, RefundRow>
     */
    private function cancelledPurchases(Wallet $wallet, CarbonImmutable $since): array
    {
        return CardPurchase::query()
            ->whereRelation('card', 'wallet_id', $wallet->id)
            ->whereIn('status', [PurchaseStatus::Cancelled, PurchaseStatus::Expired])
            ->where('authorized_on', '>=', $since->toDateString())
            ->get()
            ->map(fn (CardPurchase $purchase): array => [
                'date' => $purchase->authorized_on,
                'what' => 'Compra cancelada',
                'who' => $purchase->merchant_name,
                'amount' => Money::label($purchase->amount_cents),
                'status' => 'Limite devolvido',
                'tone' => 'ok',
                'deadline' => $purchase->status === PurchaseStatus::Expired ? 'A loja não confirmou no prazo' : 'Não chegou à fatura',
                'url' => null,
            ])->all();
    }

    /**
     * @return array<int, RefundRow>
     */
    private function cardRefunds(Wallet $wallet, CarbonImmutable $since): array
    {
        $refunds = CardRefund::query()
            ->with(['purchase', 'transaction'])
            ->whereHas('purchase', fn (Builder $purchase): Builder => $purchase->whereRelation('card', 'wallet_id', $wallet->id))
            ->whereRelation('transaction', 'business_date', '>=', $since->toDateString())
            ->get();
        $items = CardInvoiceItem::query()->with('invoice')->whereIn('ledger_transaction_id', $refunds->pluck('ledger_transaction_id'))->get()->groupBy('ledger_transaction_id');

        return $refunds->map(fn (CardRefund $refund): array => [
            'date' => $refund->transaction->business_date,
            'what' => 'Estorno de compra',
            'who' => $refund->purchase->merchant_name,
            'amount' => Money::label($refund->amount_cents),
            'status' => 'Crédito na fatura',
            'tone' => 'ok',
            ...$this->invoicesOf($items[$refund->ledger_transaction_id]),
        ])->all();
    }

    /**
     * O estorno de compra parcelada sai de mais de uma fatura. O link leva à primeira.
     *
     * @param  Collection<int, CardInvoiceItem>  $items
     * @return array{deadline: string, url: string}
     */
    private function invoicesOf(Collection $items): array
    {
        $invoices = $items->pluck('invoice')->unique('id')->sortBy('number')->values();
        [$first, $last] = [$invoices->firstOrFail(), $invoices->last()];

        return [
            'deadline' => $invoices->count() === 1 ? "Na fatura de {$first->month()}" : "Nas faturas de {$first->month()} a {$last->month()}",
            'url' => route('cards.invoice', $first->id),
        ];
    }

    /**
     * @return array<int, RefundRow>
     */
    private function cardDisputes(Wallet $wallet, CarbonImmutable $since): array
    {
        return CardDispute::query()
            ->with(['purchase', 'provisional'])
            ->whereHas('purchase', fn (Builder $purchase): Builder => $purchase->whereRelation('card', 'wallet_id', $wallet->id))
            ->whereRelation('provisional', 'business_date', '>=', $since->toDateString())
            ->get()
            ->map(fn (CardDispute $dispute): array => [
                'date' => $dispute->provisional->business_date,
                'what' => 'Contestação de compra',
                'who' => $dispute->purchase->merchant_name,
                'amount' => Money::label($dispute->amount_cents),
                'status' => $dispute->status === DisputeStatus::Open ? 'Crédito provisório' : $dispute->status->label(),
                'tone' => match ($dispute->status) {
                    DisputeStatus::Open => 'warn',
                    DisputeStatus::Won, DisputeStatus::WonByTimeout => 'ok',
                    DisputeStatus::Lost => 'error',
                },
                'deadline' => $this->deadline($dispute->status === DisputeStatus::Open, $dispute->due_on, $dispute->decided_at),
                'url' => route('cards.dispute', $dispute->card_purchase_id),
            ])->all();
    }

    private function deadline(bool $isOpen, CarbonInterface $dueOn, ?CarbonInterface $decidedAt): string
    {
        return $isOpen || is_null($decidedAt) ? "Resposta até {$dueOn->format('d/m/Y')}" : "Encerrada em {$decidedAt->format('d/m/Y')}";
    }
}

<?php

declare(strict_types=1);

namespace App\Livewire\Receipt;

use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Models\PixRefund;
use App\Models\Wallet;
use App\Services\Pix\PixMedService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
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

    /**
     * @return array<string, mixed>
     */
    private function pixDetails(?PixPayment $pix, Wallet $wallet, PixRefundService $refunds, PixMedService $contests): array
    {
        if (is_null($pix)) {
            return [];
        }

        return [
            'pix' => $pix,
            'pixAmount' => Money::label($pix->amount_cents),
            'pixRefund' => $pix->refunds->firstWhere('ledger_transaction_id', $this->transactionId),
            'pixRefunds' => $pix->refunds->map(fn (PixRefund $refund): array => [
                'id' => $refund->return_id,
                'transactionId' => $refund->ledger_transaction_id,
                'date' => $refund->created_at->format('d/m/Y \à\s H:i'),
                'amount' => Money::label($refund->amount_cents),
            ])->all(),
            'pixRefundUrl' => $pix->receiver_wallet_id === $wallet->id && $refunds->isOpen($pix) ? route('pix.refund', $pix->id) : null,
            'pixContest' => $this->contestLabel($pix, $wallet, $contests),
        ];
    }

    private function contestLabel(PixPayment $pix, Wallet $wallet, PixMedService $contests): ?string
    {
        return match (true) {
            $pix->payer_wallet_id === $wallet->id && PixMedCase::query()->where('pix_payment_id', $pix->id)->exists() => 'Ver a contestação',
            is_null($contests->refusal($wallet, $pix)) => 'Contestar por golpe',
            default => null,
        };
    }

    public function render(ReceiptService $receiptService, PixPaymentService $pixPayments, PixRefundService $pixRefunds, PixMedService $contests): View
    {
        $wallet = $this->account();
        $entry = $receiptService->find($wallet, $this->transactionId) ?? abort(404);
        $transaction = $entry->transaction;
        $pix = $pixPayments->findByTransaction($wallet, $transaction->id);
        $parties = is_null($pix)
            ? $receiptService->parties($transaction)
            : $receiptService->pixParties($pix, abs($entry->amount_cents), $transaction->kind === 'pix_refund');

        return view('livewire.receipt.show', [
            ...$this->pixDetails($pix, $wallet, $pixRefunds, $contests),
            'transaction' => $transaction,
            'title' => $transaction->type->label ?? $entry->memo,
            'memo' => $entry->memo,
            'amount' => Money::label(abs($entry->amount_cents)),
            'isCredit' => $entry->isCredit(),
            'from' => $this->withAmounts($parties['from']),
            'to' => $this->withAmounts($parties['to']),
            'businessDate' => $transaction->business_date->format('d/m/Y'),
            'registeredAt' => $transaction->created_at->format('d/m/Y \à\s H:i:s'),
            'reversedIdentifier' => is_null($pix) ? $transaction->reverses?->identifier() : null,
        ]);
    }
}

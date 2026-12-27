<?php

declare(strict_types=1);

namespace App\Livewire\Pix;

use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\PixPayment;
use App\Models\PixRefund;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Refund extends Component
{
    use MovesMoney;

    public string $amount = '';

    public string $description = '';

    #[Locked]
    public int $paymentId = 0;

    #[Locked]
    public ?int $transactionId = null;

    #[Locked]
    public int $refundedCents = 0;

    public function mount(PixPaymentService $payments, string|int $payment): void
    {
        $this->paymentId = (int) $payment;
        $this->amount = Money::digits($this->payment($payments)->refundableCents());
    }

    public function refund(PixPaymentService $payments, PixRefundService $refunds): void
    {
        if (! is_null($this->transactionId)) {
            return;
        }

        $wallet = $this->account();
        $payment = $this->payment($payments);
        $this->limitActions('amount');
        $this->validate(['description' => ['string', 'max:140']]);
        $cents = $this->cents('amount');
        $confirmation = $this->confirmation();

        if (is_null($confirmation)) {
            return;
        }

        $description = mb_trim($this->description);
        $refund = $this->moveMoney('amount', fn (): PixRefund => $refunds->refund($wallet, $payment, $cents, $this->operationKey, $confirmation, $description === '' ? null : $description));

        $this->transactionId = $refund->ledger_transaction_id;
        $this->refundedCents = $refund->amount_cents;
    }

    private function payment(PixPaymentService $payments): PixPayment
    {
        return $payments->received($this->account(), $this->paymentId) ?? abort(404);
    }

    public function render(PixPaymentService $payments, PixRefundService $refunds, WalletService $walletService): View
    {
        $payment = $this->payment($payments);

        return view('livewire.pix.refund', [
            'payment' => $payment,
            'original' => Money::label($payment->amount_cents),
            'returned' => Money::label($payment->refunded_cents),
            'refundable' => Money::label($payment->refundableCents()),
            'available' => Money::label($walletService->getAvailableBalance($this->account())),
            'deadline' => $refunds->deadline($payment)->format('d/m/Y'),
            'closedReason' => $refunds->closedReason($payment),
            'refundedAmount' => Money::label($this->refundedCents),
        ]);
    }
}

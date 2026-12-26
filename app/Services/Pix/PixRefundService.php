<?php

declare(strict_types=1);

namespace App\Services\Pix;

use App\Domain\Ledger\Posting;
use App\Domain\Money;
use App\Domain\Pix\EndToEndId;
use App\Domain\Pix\MedStatus;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Exceptions\Wallet\WalletException;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Models\PixRefund;
use App\Models\Wallet;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\RecentConfirmation;
use App\Services\Ledger\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class PixRefundService
{
    public function __construct(private LedgerService $ledger, private BusinessDate $businessDate) {}

    /**
     * O UPDATE vem depois do lançamento e só quando ele é novo: antes, a devolução repetida somaria de novo em refunded_cents.
     *
     * @throws WalletException
     */
    public function refund(
        Wallet $wallet,
        PixPayment $payment,
        int $cents,
        string $operationKey,
        RecentConfirmation $confirmation,
        ?string $description = null,
    ): PixRefund {
        if ($payment->receiver_wallet_id !== $wallet->id) {
            throw new WalletException('Só quem recebeu o Pix pode devolver.');
        }

        try {
            return DB::transaction(fn (): PixRefund => $this->record($wallet, $payment, $cents, $operationKey, $description), LedgerService::DEADLOCK_ATTEMPTS);
        } catch (InsufficientBalanceException $exception) {
            Log::channel('banking')->warning('[WARN] devolução de Pix sem saldo', ['pix_payment_id' => $payment->id, 'message' => $exception->getMessage()]);

            throw new WalletException('Devolução não concluída. Saldo insuficiente.');
        }
    }

    public function deadline(PixPayment $payment): CarbonImmutable
    {
        return CarbonImmutable::parse($payment->transaction->business_date)->addDays(config('pix.refund_days'));
    }

    public function isOpen(PixPayment $payment): bool
    {
        return is_null($this->closedReason($payment));
    }

    public function closedReason(PixPayment $payment): ?string
    {
        return match (true) {
            $payment->refundableCents() <= 0 => 'Este Pix não pode mais ser devolvido: o valor inteiro já voltou.',
            $this->businessDate->today()->greaterThan($this->deadline($payment)) => 'Este Pix não pode mais ser devolvido: o prazo passou.',
            $this->isContested($payment) => 'Este Pix está em análise por contestação. O banco decide a devolução.',
            default => null,
        };
    }

    /**
     * Quem abre ou decide a contestação trava a conta de quem recebeu, a mesma que a devolução debita.
     */
    private function isContested(PixPayment $payment): bool
    {
        return PixMedCase::query()->where('pix_payment_id', $payment->id)->where('status', MedStatus::Analysing)->exists();
    }

    /**
     * @throws WalletException
     */
    private function record(Wallet $wallet, PixPayment $payment, int $cents, string $operationKey, ?string $description): PixRefund
    {
        $payer = is_null($payment->payer_wallet_id) ? 'settlement' : "customer:{$payment->payer_wallet_id}";
        $original = "Pix de {$payment->created_at->format('d/m/Y \à\s H:i')}";

        $transaction = $this->ledger->post("pix-refund:{$payment->id}:{$operationKey}", 'pix_refund', (new Posting)
            ->debit("customer:{$wallet->id}", $cents, "Devolução para {$payment->payer_name}, do {$original}")
            ->credit($payer, $cents, "Devolução de {$payment->receiver_name}, do {$original}"), ['description' => $description], $payment->ledger_transaction_id);

        if (! $transaction->wasRecentlyCreated) {
            return PixRefund::query()->where('ledger_transaction_id', $transaction->id)->sole();
        }

        if ($this->isContested($payment)) {
            throw new WalletException('Este Pix está em análise por contestação. O banco decide a devolução.');
        }

        if ($this->businessDate->today()->greaterThan($this->deadline($payment))) {
            throw new WalletException('Devolução não concluída. Já passou o prazo de '.config('pix.refund_days').' dias.');
        }

        $updated = PixPayment::query()
            ->whereKey($payment->id)
            ->whereRaw('refunded_cents + ? <= amount_cents', [$cents])
            ->increment('refunded_cents', $cents);

        if ($updated !== 1) {
            $remaining = PixPayment::query()->findOrFail($payment->id)->refundableCents();

            throw new WalletException('Devolução não concluída. O valor passa do que resta devolver: '.Money::label($remaining).'.');
        }

        return PixRefund::query()->create([
            'pix_payment_id' => $payment->id,
            'ledger_transaction_id' => $transaction->id,
            'return_id' => EndToEndId::refund(config('pix.institution.ispb'), now()),
            'amount_cents' => $cents,
            'description' => $description,
        ]);
    }
}

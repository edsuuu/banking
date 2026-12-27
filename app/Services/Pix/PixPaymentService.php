<?php

declare(strict_types=1);

namespace App\Services\Pix;

use App\Domain\Fraud\FraudOperation;
use App\Domain\Ledger\Posting;
use App\Domain\Pix\EndToEndId;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixOrigin;
use App\Domain\Pix\PixParty;
use App\Exceptions\Wallet\WalletException;
use App\Models\FraudReview;
use App\Models\LedgerTransaction;
use App\Models\PixKeyRegistration;
use App\Models\PixPayment;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Fraud\FraudScreening;
use App\Services\Fraud\ScreenedOperation;
use App\Services\Ledger\LedgerService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final readonly class PixPaymentService
{
    public function __construct(
        private LedgerService $ledger,
        private PixDirectoryService $directory,
        private PixLimitService $limits,
        private FraudScreening $screening,
    ) {}

    /**
     * $reviewedRegistrationId é o cadastro da chave que a pessoa viu na conferência, nulo no banco de fora. Se a
     * chave trocou de dono desde então, o dinheiro não sai. Segurado para conferência ou recusado, sobe exceção:
     * OperationHeldException ou OperationDeniedException.
     *
     * @throws WalletException
     */
    public function send(
        Wallet $wallet,
        PixKey $key,
        ?int $reviewedRegistrationId,
        int $cents,
        PixOrigin $origin,
        string $operationKey,
        RecentConfirmation $confirmation,
        ?string $description = null,
        ?string $txid = null,
    ): PixPayment {
        $ledgerKey = "pix:{$wallet->id}:{$operationKey}";
        $receiver = $this->directory->find($key);

        if ($receiver?->walletId === $wallet->id) {
            throw new WalletException('Essa chave é sua. Informe a chave de outra pessoa.');
        }

        if (is_null($receiver) || $receiver->registrationId !== $reviewedRegistrationId) {
            $this->screening->assertNotReviewed($wallet, $ledgerKey);

            return $this->alreadySent($ledgerKey) ?? throw new WalletException('Essa chave mudou desde a conferência. Volte e confira o destino de novo.');
        }

        $request = ['key' => $key->value, 'origin' => $origin->value, 'txid' => $txid, 'description' => $description];
        $operation = new ScreenedOperation($wallet, FraudOperation::Pix, $ledgerKey, $cents, [
            'to_wallet_id' => $receiver->walletId,
            'registration_id' => $receiver->registrationId,
            'external_key' => is_null($receiver->walletId) ? $key->value : null,
            'origin' => $origin->value,
            'txid' => $txid,
            'description' => $description,
        ]);

        return $this->screening->run(
            $operation,
            fn (): PixPayment => $this->record($ledgerKey, $this->directory->partyOf($wallet), $receiver, $cents, $request, $wallet),
            fn () => $this->limits->consume($wallet, $receiver, $cents),
        );
    }

    /**
     * Executa o que o operador aprovou, com a chave do pedido, se a chave Pix ainda leva à mesma conta. O limite já foi
     * gasto quando a operação foi segurada.
     *
     * @throws WalletException
     */
    public function resume(FraudReview $review): PixPayment
    {
        $payload = $review->payload;
        $registration = PixKeyRegistration::query()->where('wallet_id', $payload['to_wallet_id'])->whereKey($payload['registration_id'])->first();
        $key = $payload['external_key'] ?? $registration?->key;
        $receiver = is_null($registration) ? $this->directory->external((string) $key) : $this->directory->partyOf($registration->wallet, $registration->id);

        if (is_null($receiver)) {
            throw new WalletException('A chave Pix de destino mudou depois do pedido. Esta operação só pode ser rejeitada.');
        }

        return $this->record($review->request_key, $this->directory->partyOf($review->wallet), $receiver, $review->amount_cents, [
            'key' => $key,
            'origin' => $payload['origin'],
            'txid' => $payload['txid'],
            'description' => $payload['description'],
        ]);
    }

    /**
     * Pix que chega do banco de fora. Só o simulador chama.
     *
     * @throws WalletException
     */
    public function receive(Wallet $wallet, PixParty $payer, int $cents, string $operationKey): PixPayment
    {
        return $this->record("pix-in:{$wallet->id}:{$operationKey}", $payer, $this->directory->partyOf($wallet), $cents, [
            'key' => null,
            'origin' => PixOrigin::Simulator->value,
            'txid' => null,
            'description' => null,
        ]);
    }

    /**
     * @return Collection<int, PixPayment>
     */
    public function recent(Wallet $wallet, int $count = 8): Collection
    {
        return $this->paymentsOf($wallet)->latest('id')->limit($count)->get();
    }

    /**
     * O Pix de um lançamento, do pagamento ou de uma devolução dele.
     */
    public function findByTransaction(Wallet $wallet, int $transactionId): ?PixPayment
    {
        return $this->paymentsOf($wallet)->with('refunds')
            ->where(fn (Builder $payment): Builder => $payment
                ->where('ledger_transaction_id', $transactionId)
                ->orWhereHas('refunds', fn (Builder $refund): Builder => $refund->where('ledger_transaction_id', $transactionId)))
            ->first();
    }

    public function received(Wallet $wallet, int $paymentId): ?PixPayment
    {
        return PixPayment::query()->with('transaction')->where('receiver_wallet_id', $wallet->id)->find($paymentId);
    }

    /**
     * @return Builder<PixPayment>
     */
    private function paymentsOf(Wallet $wallet): Builder
    {
        return PixPayment::query()->where(fn (Builder $payment): Builder => $payment
            ->where('payer_wallet_id', $wallet->id)
            ->orWhere('receiver_wallet_id', $wallet->id));
    }

    /**
     * @param  array{key: string|null, origin: string, txid: string|null, description: string|null}  $request
     *
     * @throws WalletException
     */
    private function record(string $ledgerKey, PixParty $payer, PixParty $receiver, int $cents, array $request, ?Wallet $limited = null): PixPayment
    {
        return DB::transaction(function () use ($ledgerKey, $payer, $receiver, $cents, $request, $limited): PixPayment {
            $transaction = $this->ledger->post($ledgerKey, 'pix', (new Posting)
                ->debit($payer->accountCode(), $cents, "Pix enviado para {$receiver->name}")
                ->credit($receiver->accountCode(), $cents, "Pix recebido de {$payer->name}"), $request);

            if (! $transaction->wasRecentlyCreated) {
                return PixPayment::query()->where('ledger_transaction_id', $transaction->id)->sole();
            }

            if (! is_null($limited)) {
                $this->limits->consume($limited, $receiver, $cents);
            }

            return PixPayment::query()->create([
                ...$request,
                'end_to_end_id' => EndToEndId::payment($payer->ispb, now()),
                'ledger_transaction_id' => $transaction->id,
                'payer_wallet_id' => $payer->walletId,
                'payer_name' => $payer->name,
                'payer_document' => $payer->document,
                'payer_institution' => $payer->institution,
                'receiver_wallet_id' => $receiver->walletId,
                'receiver_name' => $receiver->name,
                'receiver_document' => $receiver->document,
                'receiver_institution' => $receiver->institution,
                'amount_cents' => $cents,
            ]);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    private function alreadySent(string $ledgerKey): ?PixPayment
    {
        $transactionId = LedgerTransaction::query()->where('idempotency_key', $ledgerKey)->value('id');

        return is_null($transactionId) ? null : PixPayment::query()->where('ledger_transaction_id', $transactionId)->first();
    }
}

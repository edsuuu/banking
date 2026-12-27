<?php

declare(strict_types=1);

namespace App\Services\Wallet\Operations;

use App\Domain\Fraud\FraudOperation;
use App\Domain\Ledger\Posting;
use App\Exceptions\Wallet\WalletException;
use App\Models\FraudReview;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Fraud\FraudScreening;
use App\Services\Fraud\ScreenedOperation;
use App\Services\Ledger\LedgerService;
use App\Services\Pix\PixLimitService;
use App\Services\Wallet\Contracts\TransferServiceInterface;
use Illuminate\Support\Facades\DB;

final readonly class TransferService implements TransferServiceInterface
{
    public function __construct(private LedgerService $ledger, private PixLimitService $pixLimits, private FraudScreening $screening) {}

    /**
     * Segurada para conferência ou recusada, sobe exceção: OperationHeldException ou OperationDeniedException.
     *
     * @throws WalletException
     */
    public function transfer(Wallet $from, Wallet $to, int $cents, string $key, RecentConfirmation $confirmation): LedgerTransaction
    {
        if ($from->is($to)) {
            throw new WalletException('Essa é a sua própria conta. Informe a conta de outra pessoa.');
        }

        $operation = new ScreenedOperation($from, FraudOperation::Transfer, "transfer:{$from->id}:{$key}", $cents, ['to_wallet_id' => $to->id]);

        return $this->screening->run(
            $operation,
            fn (): LedgerTransaction => $this->execute($from, $to, $cents, $operation->requestKey, consumesLimit: true),
            fn () => $this->pixLimits->consumeTransfer($from, $to, $cents),
        );
    }

    /**
     * Executa o que o operador aprovou, com a chave do pedido. O limite já foi gasto quando a operação foi segurada.
     *
     * @throws WalletException
     */
    public function resume(FraudReview $review): LedgerTransaction
    {
        $to = $review->destination() ?? throw new WalletException('A conta de destino não existe mais. Esta operação só pode ser rejeitada.');

        return $this->execute($review->wallet, $to, $review->amount_cents, $review->request_key, consumesLimit: false);
    }

    /**
     * @throws WalletException
     */
    private function execute(Wallet $from, Wallet $to, int $cents, string $ledgerKey, bool $consumesLimit): LedgerTransaction
    {
        return DB::transaction(function () use ($from, $to, $cents, $ledgerKey, $consumesLimit): LedgerTransaction {
            $transaction = $this->ledger->post($ledgerKey, 'transfer', (new Posting)
                ->debit("customer:{$from->id}", $cents, "Transferência para {$to->business->holderName()}")
                ->credit("customer:{$to->id}", $cents, "Transferência de {$from->business->holderName()}"));

            if ($transaction->wasRecentlyCreated && $consumesLimit) {
                $this->pixLimits->consumeTransfer($from, $to, $cents);
            }

            return $transaction;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }
}

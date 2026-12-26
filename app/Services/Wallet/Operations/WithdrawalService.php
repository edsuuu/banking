<?php

declare(strict_types=1);

namespace App\Services\Wallet\Operations;

use App\Domain\Ledger\Posting;
use App\Domain\Money;
use App\Exceptions\Wallet\WalletException;
use App\Exceptions\Wallet\WithdrawalException;
use App\Models\BankAccount;
use App\Models\LedgerTransaction;
use App\Models\TransactionStatus;
use App\Models\Wallet;
use App\Models\WithdrawalMethod;
use App\Models\WithdrawalRequest;
use App\Services\Bank\RecentConfirmation;
use App\Services\Ledger\LedgerService;
use App\Services\Wallet\Contracts\WithdrawalServiceInterface;
use Illuminate\Support\Facades\DB;

final readonly class WithdrawalService implements WithdrawalServiceInterface
{
    private const array BANK_ACCOUNT_FIELDS = [
        'bank_code', 'bank_name', 'agency', 'account', 'account_type', 'holder_name', 'holder_document', 'pix_key_type', 'pix_key',
    ];

    public function __construct(private LedgerService $ledger) {}

    /**
     * @throws WalletException
     */
    public function requestWithdrawal(
        Wallet $wallet,
        int $cents,
        int $withdrawalMethodId,
        BankAccount $bankAccount,
        string $key,
        RecentConfirmation $confirmation
    ): WithdrawalRequest {
        if ($bankAccount->business_id !== $wallet->business_id) {
            throw new WalletException('O saque só vai para uma conta bancária cadastrada por você.');
        }

        $method = WithdrawalMethod::query()->where('is_active', true)->findOrFail($withdrawalMethodId);

        return DB::transaction(function () use ($wallet, $cents, $method, $bankAccount, $key): WithdrawalRequest {
            $transaction = $this->ledger->post("withdrawal-request:{$wallet->id}:{$key}", 'withdrawal_hold', (new Posting)
                ->debit("customer:{$wallet->id}", $cents, "Saque por {$method->label} solicitado")
                ->credit("held:{$wallet->id}", $cents, "Saque por {$method->label} solicitado"), [
                    'withdrawal_method' => $method->code,
                    'bank_account_id' => $bankAccount->id,
                ]);

            if (! $transaction->wasRecentlyCreated) {
                return WithdrawalRequest::query()->where('ledger_transaction_id', $transaction->id)->sole();
            }

            return WithdrawalRequest::query()->create([
                'wallet_id' => $wallet->id,
                'amount' => (new Money($cents))->toDecimal(),
                'amount_cents' => $cents,
                'ledger_transaction_id' => $transaction->id,
                'withdrawal_method_id' => $method->id,
                'transaction_status_id' => TransactionStatus::pending()->id,
                'method' => $method->code,
                'status' => 'pending',
                'bank_account' => $bankAccount->only(self::BANK_ACCOUNT_FIELDS),
            ]);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @throws WithdrawalException
     */
    public function processWithdrawal(WithdrawalRequest $withdrawal): LedgerTransaction
    {
        return $this->finish($withdrawal, TransactionStatus::completed(), 'settle', 'withdrawal', 'settlement', 'Saque concluído');
    }

    /**
     * @throws WithdrawalException
     */
    public function cancelWithdrawal(WithdrawalRequest $withdrawal, string $reason): void
    {
        $this->finish($withdrawal, TransactionStatus::cancelled(), 'return', 'withdrawal_release', "customer:{$withdrawal->wallet_id}", 'Saque cancelado', $reason);
    }

    /**
     * @throws WithdrawalException
     */
    public function rejectWithdrawal(WithdrawalRequest $withdrawal, string $reason): void
    {
        $this->finish($withdrawal, TransactionStatus::failed(), 'return', 'withdrawal_release', "customer:{$withdrawal->wallet_id}", 'Saque recusado', $reason);
    }

    /**
     * @throws WithdrawalException
     */
    private function finish(
        WithdrawalRequest $withdrawal,
        TransactionStatus $status,
        string $step,
        string $kind,
        string $destination,
        string $memo,
        ?string $reason = null
    ): LedgerTransaction {
        $cents = $withdrawal->amount_cents;

        if (is_null($cents) || is_null($withdrawal->ledger_transaction_id)) {
            throw WithdrawalException::notPending($withdrawal->id);
        }

        return DB::transaction(function () use ($withdrawal, $status, $step, $kind, $destination, $memo, $reason, $cents): LedgerTransaction {
            // Fila de quem disputa o mesmo saque. Quem garante é o UPDATE abaixo; sem a fila, cada disputa perdida desfaz
            // a chave que os outros esperam, e no MySQL eles se travam até esgotar as tentativas.
            WithdrawalRequest::query()->whereKey($withdrawal->id)->lockForUpdate()->value('id');

            $transaction = $this->ledger->post("withdrawal:{$withdrawal->id}:{$step}", $kind, (new Posting)
                ->debit("held:{$withdrawal->wallet_id}", $cents, $memo)
                ->credit($destination, $cents, $memo), [], $step === 'return' ? $withdrawal->ledger_transaction_id : null);

            if (! $transaction->wasRecentlyCreated) {
                return $transaction;
            }

            $updated = WithdrawalRequest::query()->whereKey($withdrawal->id)->where('status', 'pending')->update([
                'transaction_status_id' => $status->id,
                'status' => $status->code,
                'processed_at' => now(),
                'failure_reason' => $reason,
            ]);

            if ($updated !== 1) {
                throw WithdrawalException::alreadyProcessed($withdrawal->id);
            }

            return $transaction;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }
}

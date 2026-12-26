<?php

declare(strict_types=1);

namespace App\Services\Wallet\Operations;

use App\Domain\Ledger\Posting;
use App\Domain\Money;
use App\Exceptions\Wallet\HoldException;
use App\Models\HoldStatus;
use App\Models\Wallet;
use App\Models\WalletHold;
use App\Services\Ledger\LedgerService;
use App\Services\Wallet\Contracts\HoldServiceInterface;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

final readonly class HoldService implements HoldServiceInterface
{
    public function __construct(private LedgerService $ledger) {}

    public function createHold(Wallet $wallet, int $cents, string $reason, string $key, ?DateTimeInterface $expiresAt = null): WalletHold
    {
        return DB::transaction(function () use ($wallet, $cents, $reason, $key, $expiresAt): WalletHold {
            $transaction = $this->ledger->post("hold-request:{$wallet->id}:{$key}", 'hold', (new Posting)
                ->debit("customer:{$wallet->id}", $cents, $reason)
                ->credit("held:{$wallet->id}", $cents, $reason));

            if (! $transaction->wasRecentlyCreated) {
                return WalletHold::query()->where('ledger_transaction_id', $transaction->id)->sole();
            }

            return WalletHold::query()->create([
                'wallet_id' => $wallet->id,
                'amount' => (new Money($cents))->toDecimal(),
                'amount_cents' => $cents,
                'ledger_transaction_id' => $transaction->id,
                'reason' => $reason,
                'hold_status_id' => HoldStatus::active()->id,
                'status' => 'active',
                'expires_at' => $expiresAt,
            ]);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @throws HoldException
     */
    public function releaseHold(WalletHold $hold): void
    {
        $this->finish($hold, HoldStatus::released());
    }

    public function expireHolds(): int
    {
        $overdue = WalletHold::query()
            ->where('status', 'active')
            ->whereNotNull('ledger_transaction_id')
            ->where('expires_at', '<', now())
            ->get();

        foreach ($overdue as $hold) {
            $this->finish($hold, HoldStatus::expired());
        }

        return $overdue->count();
    }

    /**
     * @throws HoldException
     */
    private function finish(WalletHold $hold, HoldStatus $status): void
    {
        $cents = $hold->amount_cents;

        if (is_null($cents) || is_null($hold->ledger_transaction_id)) {
            throw HoldException::notActive($hold->id);
        }

        DB::transaction(function () use ($hold, $status, $cents): void {
            $transaction = $this->ledger->post("hold:{$hold->id}:release", 'hold_release', (new Posting)
                ->debit("held:{$hold->wallet_id}", $cents, $hold->reason)
                ->credit("customer:{$hold->wallet_id}", $cents, $hold->reason), [], $hold->ledger_transaction_id);

            if (! $transaction->wasRecentlyCreated) {
                return;
            }

            $updated = WalletHold::query()->whereKey($hold->id)->where('status', 'active')->update([
                'hold_status_id' => $status->id,
                'status' => $status->code,
                'released_at' => now(),
            ]);

            if ($updated !== 1) {
                throw HoldException::notActive($hold->id);
            }
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Wallet\Queries;

use App\Domain\Blocks\BlockStatus;
use App\Domain\Consortium\BidStatus;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Ledger\AccountKind;
use App\Models\AccountBlock;
use App\Models\ConsortiumBid;
use App\Models\FraudReview;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Services\Wallet\Contracts\BalanceServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class BalanceService implements BalanceServiceInterface
{
    public function getAvailableBalance(Wallet $wallet): int
    {
        return $this->balance($wallet, AccountKind::Customer);
    }

    public function getPendingBalance(Wallet $wallet): int
    {
        return $this->balance($wallet, AccountKind::Pending);
    }

    public function getHeldBalance(Wallet $wallet): int
    {
        return $this->balance($wallet, AccountKind::Held);
    }

    /**
     * O que não é de saque, lance, bloqueio nem conferência sai pela diferença: a soma das partes é sempre o total
     * retido. Sem carteira, é a soma do banco inteiro.
     *
     * @return array{withdrawals: int, bids: int, blocks: int, reviews: int, others: int}
     */
    public function getHeldByReason(?Wallet $wallet = null): array
    {
        $ofWallet = fn (Builder $query): Builder => is_null($wallet) ? $query : $query->where('wallet_id', $wallet->id);

        $withdrawals = (int) $ofWallet(WithdrawalRequest::query())->whereNotNull('ledger_transaction_id')->where('status', 'pending')->sum('amount_cents');
        $bids = (int) ConsortiumBid::query()->where('status', BidStatus::Held)->whereHas('quota', $ofWallet)->sum('amount_cents');
        $blocks = (int) $ofWallet(AccountBlock::query())->where('status', BlockStatus::Active)->sum(DB::raw('amount_cents - pending_cents'));
        $reviews = (int) $ofWallet(FraudReview::query())->where('status', ReviewStatus::Pending)->sum('amount_cents');
        $held = (int) $ofWallet(LedgerAccount::query())->where('kind', AccountKind::Held)->sum('balance_cents');

        return [
            'withdrawals' => $withdrawals,
            'bids' => $bids,
            'blocks' => $blocks,
            'reviews' => $reviews,
            'others' => $held - $withdrawals - $bids - $blocks - $reviews,
        ];
    }

    public function getTotalBalance(Wallet $wallet): int
    {
        return (int) LedgerAccount::query()->where('wallet_id', $wallet->id)->sum('balance_cents');
    }

    /**
     * @return LengthAwarePaginator<int, LedgerEntry>
     */
    public function getTransactionHistory(Wallet $wallet, int $perPage = 15): LengthAwarePaginator
    {
        return LedgerEntry::query()
            ->with('transaction')
            ->whereHas('account', fn (Builder $account): Builder => $account->where('code', "customer:{$wallet->id}"))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Pedido sem lançamento é da carteira antiga e não mexe neste saldo.
     *
     * @return LengthAwarePaginator<int, WithdrawalRequest>
     */
    public function getWithdrawalHistory(Wallet $wallet, int $perPage = 10): LengthAwarePaginator
    {
        return $wallet->withdrawalRequests()
            ->whereNotNull('ledger_transaction_id')
            ->with(['withdrawalMethod', 'transactionStatus'])
            ->latest('id')
            ->paginate($perPage, pageName: 'saques');
    }

    private function balance(Wallet $wallet, AccountKind $kind): int
    {
        return (int) LedgerAccount::query()->where('code', "{$kind->value}:{$wallet->id}")->value('balance_cents');
    }
}

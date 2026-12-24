<?php

declare(strict_types=1);

namespace App\Services\Consortium;

use App\Domain\Consortium\BidStatus;
use App\Domain\Ledger\Posting;
use App\Exceptions\Consortium\ConsortiumException;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\WalletException;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Services\Bank\BusinessDate;
use App\Services\Ledger\LedgerService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final readonly class BidService
{
    public function __construct(private LedgerService $ledger, private BusinessDate $businessDate) {}

    /**
     * O lance é a soma das últimas parcelas em aberto, e o valor fica retido até a assembleia.
     *
     * @throws WalletException
     */
    public function place(ConsortiumQuota $quota, int $installmentCount, string $key): ConsortiumBid
    {
        $holdKey = "consortium-bid:{$quota->id}:{$key}";

        return DB::transaction(function () use ($quota, $installmentCount, $holdKey): ConsortiumBid {
            $group = ConsortiumGroup::locked($quota->consortium_group_id);
            $sent = ConsortiumBid::query()->whereRelation('hold', 'idempotency_key', $holdKey)->first();

            if (! is_null($sent) && $sent->installment_count !== $installmentCount) {
                throw new IdempotencyConflictException($holdKey);
            }

            if (! is_null($sent)) {
                return $sent;
            }

            $quota = ConsortiumQuota::query()->findOrFail($quota->id);
            $refusal = $this->refusal($quota, $group);

            if (! is_null($refusal)) {
                throw new ConsortiumException($refusal);
            }

            $maximum = $group->months - $group->nextAssembly();

            if ($installmentCount < 1 || $installmentCount > $maximum) {
                throw new ConsortiumException("O lance vai de 1 a {$maximum} parcelas.");
            }

            $cents = $this->offered($quota, $group->nextAssembly(), $installmentCount)->sum(fn (ConsortiumInstallment $installment): int => $installment->totalCents());
            $memo = "Lance da cota {$quota->number}, {$group->name}";
            $hold = $this->ledger->post($holdKey, 'consortium_bid', (new Posting)
                ->debit("customer:{$quota->wallet_id}", $cents, $memo)
                ->credit("held:{$quota->wallet_id}", $cents, $memo));

            return ConsortiumBid::query()->create([
                'consortium_quota_id' => $quota->id,
                'hold_transaction_id' => $hold->id,
                'assembly_number' => $group->nextAssembly(),
                'installment_count' => $installmentCount,
                'amount_cents' => $cents,
                'status' => BidStatus::Held,
            ]);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Cancelar de novo não muda nada. Lance decidido se recusa antes do livro-caixa, onde o erro seria falta de saldo.
     *
     * @throws WalletException
     */
    public function cancel(ConsortiumBid $bid): void
    {
        DB::transaction(function () use ($bid): void {
            ConsortiumGroup::locked($bid->quota->consortium_group_id);
            $bid = ConsortiumBid::query()->with('quota.group')->findOrFail($bid->id);

            if ($bid->status === BidStatus::Cancelled) {
                return;
            }

            if ($bid->status !== BidStatus::Held) {
                throw new ConsortiumException('Este lance já foi decidido na assembleia.');
            }

            $this->release($bid, BidStatus::Cancelled);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Devolve o valor retido. Quem chama já travou o grupo.
     *
     * @throws WalletException
     */
    public function release(ConsortiumBid $bid, BidStatus $status): void
    {
        $memo = "Lance da cota {$bid->quota->number} devolvido, {$bid->quota->group->name}";
        $transaction = $this->ledger->post("consortium-bid:{$bid->id}:release", 'consortium_bid_release', (new Posting)
            ->debit("held:{$bid->quota->wallet_id}", $bid->amount_cents, $memo)
            ->credit("customer:{$bid->quota->wallet_id}", $bid->amount_cents, $memo), [], $bid->hold_transaction_id);

        if (! $transaction->wasRecentlyCreated) {
            return;
        }

        if (ConsortiumBid::query()->whereKey($bid->id)->where('status', BidStatus::Held)->update(['status' => $status]) !== 1) {
            throw new ConsortiumException('Este lance já foi decidido na assembleia.');
        }
    }

    /**
     * As últimas parcelas em aberto, só entre as que vencem depois da assembleia do lance.
     *
     * @return Collection<int, ConsortiumInstallment>
     */
    public function offered(ConsortiumQuota $quota, int $assembly, int $installmentCount): Collection
    {
        return ConsortiumInstallment::query()
            ->where('consortium_quota_id', $quota->id)
            ->whereNull('ledger_transaction_id')
            ->where('number', '>', $assembly)
            ->orderByDesc('number')
            ->limit($installmentCount)
            ->get();
    }

    /**
     * Por que esta cota não dá lance agora. Nulo quando pode dar.
     */
    public function refusal(ConsortiumQuota $quota, ConsortiumGroup $group): ?string
    {
        return match (true) {
            $quota->isContemplated() => 'Esta cota já foi contemplada.',
            $group->isClosed() => 'O grupo já encerrou.',
            $group->nextAssembly() >= $group->months => 'Na última assembleia não há lance, só sorteio.',
            $quota->installments->contains(fn (ConsortiumInstallment $installment): bool => $installment->isOverdueOn($this->businessDate->today())) => 'Pague a parcela vencida antes de dar um lance.',
            $quota->bids()->where('status', BidStatus::Held)->exists() => 'Esta cota já tem um lance. Cancele o atual para dar outro.',
            default => null,
        };
    }
}

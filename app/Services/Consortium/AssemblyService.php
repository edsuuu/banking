<?php

declare(strict_types=1);

namespace App\Services\Consortium;

use App\Domain\Consortium\AssemblyDraw;
use App\Domain\Consortium\BidRanking;
use App\Domain\Consortium\BidStatus;
use App\Domain\Consortium\ContemplationForm;
use App\Domain\Consortium\QuotaPlan;
use App\Domain\Ledger\Posting;
use App\Exceptions\Consortium\ConsortiumException;
use App\Exceptions\Wallet\WalletException;
use App\Models\ConsortiumAssembly;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Models\LedgerAccount;
use App\Services\Bank\BusinessDate;
use App\Services\Ledger\LedgerService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class AssemblyService
{
    public function __construct(
        private LedgerService $ledger,
        private BusinessDate $businessDate,
        private BidService $bids,
    ) {}

    /**
     * Um sorteio, um lance e depois contemplações adicionais enquanto o fundo comum cobrir a carta. Tudo ou nada: se
     * cair no meio, a próxima rodada refaz com outra semente. Nulo quando ainda não é dia de assembleia.
     *
     * @throws WalletException
     */
    public function hold(ConsortiumGroup $group): ?ConsortiumAssembly
    {
        return DB::transaction(function () use ($group): ?ConsortiumAssembly {
            $group = ConsortiumGroup::locked($group->id);
            $number = $group->nextAssembly();
            $today = $this->businessDate->today();

            if ($group->isClosed() || $group->assemblyDate($number)->greaterThan($today)) {
                return null;
            }

            if (ConsortiumGroup::query()->whereKey($group->id)->where('held_assemblies', $number - 1)->update(['held_assemblies' => $number]) !== 1) {
                throw new ConsortiumException('Esta assembleia já aconteceu.');
            }

            $quotas = $this->quotasOf($group, $number);
            $this->lockCustomers($quotas);
            $competing = $quotas->filter(fn (ConsortiumQuota $quota): bool => ! $quota->isContemplated());
            $late = $quotas->filter($this->isLate(...));
            $seed = bin2hex(random_bytes(16));
            $order = AssemblyDraw::order($seed, array_values($competing->diff($late)->pluck('number')->all()));
            $minutes = [
                'number' => $number,
                'held_on' => $today,
                'seed' => $seed,
                'draw_order' => $order,
                'disqualified' => array_values($competing->intersect($late)->pluck('number')->all()),
                'current_count' => $quotas->count() - $late->count(),
                'overdue_count' => $late->count(),
                'contemplated_count' => $quotas->count() - $competing->count(),
                'fund_before_cents' => $group->fundCents(),
                'reserve_before_cents' => $group->reserveCents(),
            ];

            $waiting = array_map(fn (int $number): ConsortiumQuota => $quotas->where('number', $number)->sole(), $order);
            $covered = $number === $group->months ? $this->close($group, $number, $quotas, $waiting) : $this->contemplate($group, $number, $waiting);

            $this->releaseLosers($group);
            $assembly = $group->assemblies()->create([...$minutes, ...$covered, 'fund_after_cents' => $group->fundCents(), 'reserve_after_cents' => $group->reserveCents()]);
            Log::channel('banking')->info('[INFO] assembleia de consórcio realizada', ['consortium_group_id' => $group->id, 'number' => $number]);

            return $assembly;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * @return Collection<int, ConsortiumQuota>
     */
    private function quotasOf(ConsortiumGroup $group, int $number): Collection
    {
        return $group->quotas()->whereNotNull('wallet_id')
            ->withExists(['installments as is_late' => fn (Builder $query): Builder => $query->whereNull('ledger_transaction_id')->where('number', '<=', $number)])
            ->withSum(['installments as paid_fund_cents' => fn (Builder $query): Builder => $query->whereNotNull('ledger_transaction_id')], 'fund_cents')
            ->get();
    }

    /**
     * A assembleia lança na ordem do sorteio e dos lances. Travar antes todos os clientes, em ordem de id, é o que
     * impede que ela e uma transferência entre dois deles se travem.
     *
     * @param  Collection<int, ConsortiumQuota>  $quotas
     */
    private function lockCustomers(Collection $quotas): void
    {
        $ids = LedgerAccount::query()->whereIn('wallet_id', $quotas->pluck('wallet_id'))->pluck('id');
        LedgerAccount::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    private function isLate(ConsortiumQuota $quota): bool
    {
        return (bool) $quota->getAttribute('is_late');
    }

    /**
     * @param  list<ConsortiumQuota>  $waiting
     * @return array<string, int>
     */
    private function contemplate(ConsortiumGroup $group, int $number, array $waiting): array
    {
        if ($waiting !== [] && $group->fundCents() >= $group->credit_cents) {
            $this->deliver($group, $number, array_shift($waiting), ContemplationForm::Draw);
        }

        $winner = $this->settleBestBid($group, $waiting);

        if (! is_null($winner)) {
            $this->deliver($group, $number, $winner, ContemplationForm::Bid);
            $waiting = array_values(array_filter($waiting, fn (ConsortiumQuota $quota): bool => ! $quota->is($winner)));
        }

        while ($waiting !== [] && $group->fundCents() >= $group->credit_cents) {
            $this->deliver($group, $number, array_shift($waiting), ContemplationForm::Additional);
        }

        return [];
    }

    /**
     * Só o maior lance vale, e só se o fundo comum mais a parte dele que cabe ao fundo cobrem a carta.
     *
     * @param  list<ConsortiumQuota>  $waiting
     */
    private function settleBestBid(ConsortiumGroup $group, array $waiting): ?ConsortiumQuota
    {
        $bids = $this->heldBids($group)->keyBy(fn (ConsortiumBid $bid): int => $bid->quota->number);
        $best = BidRanking::best($bids->map(fn (ConsortiumBid $bid): int => $bid->amount_cents)->all(), array_map(fn (ConsortiumQuota $quota): int => $quota->number, $waiting));
        $bid = is_null($best) ? null : $bids->get($best);

        if (is_null($bid)) {
            return null;
        }

        $installments = $this->bids->offered($bid->quota, $bid->assembly_number, $bid->installment_count);
        $parts = ['fund_cents' => (int) $installments->sum('fund_cents'), 'reserve_cents' => (int) $installments->sum('reserve_cents'), 'fee_cents' => (int) $installments->sum('fee_cents')];

        if ($group->fundCents() + $parts['fund_cents'] < $group->credit_cents) {
            return null;
        }

        $transaction = $this->ledger->post("consortium-bid:{$bid->id}:settlement", 'consortium_bid_settlement', QuotaPlan::payment(
            "held:{$bid->quota->wallet_id}", $group->id, $parts, "Lance vencedor da cota {$bid->quota->number}, {$group->name}",
        ));
        $paid = ConsortiumInstallment::query()->whereKey($installments->modelKeys())->whereNull('ledger_transaction_id')->update([
            'ledger_transaction_id' => $transaction->id,
            'consortium_bid_id' => $bid->id,
            'paid_on' => $this->businessDate->today(),
        ]);
        $won = ConsortiumBid::query()->whereKey($bid->id)->where('status', BidStatus::Held)->update(['status' => BidStatus::Won]);

        if ($paid !== $bid->installment_count || $won !== 1 || array_sum($parts) !== $bid->amount_cents) {
            throw new ConsortiumException("O lance {$bid->id} não bate com as parcelas que ele quita.");
        }

        return $bid->quota;
    }

    /**
     * Restituições primeiro, com o fundo comum; depois as cartas, que a reserva completa. O que ainda faltar é
     * adiantado pelo banco. A reserva nunca paga restituição: a resolução não põe isso entre os usos dela.
     *
     * @param  Collection<int, ConsortiumQuota>  $quotas
     * @param  list<ConsortiumQuota>  $waiting
     * @return array{reserve_used_cents: int, advance_cents: int}
     */
    private function close(ConsortiumGroup $group, int $number, Collection $quotas, array $waiting): array
    {
        $excluded = $quotas->filter(fn (ConsortiumQuota $quota): bool => $this->isLate($quota) && ! $quota->isContemplated());
        $advance = max(0, (int) $excluded->sum('paid_fund_cents') - $group->fundCents());
        $this->cover($group, $number, 'restituicoes', 0, $advance);

        foreach ($excluded as $quota) {
            $this->refund($group, $number, $quota);
        }

        $missing = max(0, count($waiting) * $group->credit_cents - $group->fundCents());
        $reserve = min($missing, $group->reserveCents());
        $this->cover($group, $number, 'cartas', $reserve, $missing - $reserve);

        foreach ($waiting as $index => $quota) {
            $this->deliver($group, $number, $quota, $index === 0 ? ContemplationForm::Draw : ContemplationForm::Additional);
        }

        $this->shareReserve($group, $number, $quotas->reject($this->isLate(...)));
        ConsortiumGroup::query()->whereKey($group->id)->update(['closed_on' => $this->businessDate->today()]);

        return ['reserve_used_cents' => $reserve, 'advance_cents' => $advance + $missing - $reserve];
    }

    private function cover(ConsortiumGroup $group, int $number, string $purpose, int $reserveCents, int $advanceCents): void
    {
        if ($reserveCents + $advanceCents === 0) {
            return;
        }

        $memo = "Cobertura do fundo comum, {$group->name}";
        $posting = (new Posting)->credit("consortium_fund:{$group->id}", $reserveCents + $advanceCents, $memo);

        foreach (array_filter(["consortium_reserve:{$group->id}" => $reserveCents, "consortium_receivable:{$group->id}" => $advanceCents]) as $code => $cents) {
            $posting = $posting->debit($code, $cents, $memo);
        }

        $this->ledger->post("assembly:{$group->id}:{$number}:cobertura:{$purpose}", 'consortium_cover', $posting);
    }

    private function deliver(ConsortiumGroup $group, int $number, ConsortiumQuota $quota, ContemplationForm $form): void
    {
        $memo = "Carta de crédito da cota {$quota->number}, {$group->name}";
        $transaction = $this->ledger->post("assembly:{$group->id}:{$number}:carta:{$quota->id}", 'consortium_credit', (new Posting)
            ->debit("consortium_fund:{$group->id}", $group->credit_cents, $memo)
            ->credit("customer:{$quota->wallet_id}", $group->credit_cents, $memo));

        $updated = ConsortiumQuota::query()->whereKey($quota->id)->whereNull('contemplated_assembly')->update([
            'contemplated_assembly' => $number,
            'contemplation_form' => $form,
            'credit_transaction_id' => $transaction->id,
        ]);

        if ($updated !== 1) {
            throw new ConsortiumException("A cota {$quota->number} já tinha sido contemplada.");
        }
    }

    private function refund(ConsortiumGroup $group, int $number, ConsortiumQuota $quota): void
    {
        $cents = (int) $quota->getAttribute('paid_fund_cents');

        if ($cents > 0) {
            $memo = "Restituição da cota {$quota->number}, {$group->name}";
            $this->ledger->post("assembly:{$group->id}:{$number}:restituicao:{$quota->id}", 'consortium_refund', (new Posting)
                ->debit("consortium_fund:{$group->id}", $cents, $memo)
                ->credit("customer:{$quota->wallet_id}", $cents, $memo));
        }

        ConsortiumQuota::query()->whereKey($quota->id)->update(['refund_cents' => $cents]);
    }

    /**
     * Partes iguais entre quem pagou tudo, com o centavo que sobra para a cota de menor número. Sem ninguém nessa
     * condição, a sobra fica na reserva.
     *
     * @param  Collection<int, ConsortiumQuota>  $paid
     */
    private function shareReserve(ConsortiumGroup $group, int $number, Collection $paid): void
    {
        $left = $group->reserveCents();

        if ($left === 0 || $paid->isEmpty()) {
            return;
        }

        $equal = intdiv($left, $paid->count());

        foreach ($paid->values() as $index => $quota) {
            $cents = $index === 0 ? $left - $equal * ($paid->count() - 1) : $equal;

            if ($cents === 0) {
                continue;
            }

            $memo = "Rateio do fundo de reserva, cota {$quota->number}, {$group->name}";
            $this->ledger->post("assembly:{$group->id}:{$number}:rateio:{$quota->id}", 'consortium_reserve_share', (new Posting)
                ->debit("consortium_reserve:{$group->id}", $cents, $memo)
                ->credit("customer:{$quota->wallet_id}", $cents, $memo));
            ConsortiumQuota::query()->whereKey($quota->id)->update(['reserve_share_cents' => $cents]);
        }
    }

    private function releaseLosers(ConsortiumGroup $group): void
    {
        foreach ($this->heldBids($group) as $bid) {
            $this->bids->release($bid, BidStatus::Lost);
        }
    }

    /**
     * @return Collection<int, ConsortiumBid>
     */
    private function heldBids(ConsortiumGroup $group): Collection
    {
        return ConsortiumBid::query()->with('quota.group')
            ->where('status', BidStatus::Held)
            ->whereRelation('quota', 'consortium_group_id', $group->id)
            ->orderBy('id')
            ->get();
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Consortium;

use App\Domain\Consortium\QuotaPlan;
use App\Exceptions\Consortium\ConsortiumException;
use App\Exceptions\Ledger\AccountNotOpenException;
use App\Exceptions\Wallet\WalletException;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Services\Bank\BusinessDate;
use App\Services\Ledger\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Adesão, parcela, lance e assembleia do mesmo grupo travam antes a linha dele: só um acontece por vez.
 */
final readonly class ConsortiumService
{
    public function __construct(private LedgerService $ledger, private BusinessDate $businessDate) {}

    /**
     * @throws ConsortiumException
     */
    public function openGroup(string $name, int $creditCents, int $months, int $quotas, CarbonImmutable $firstDueDate): ConsortiumGroup
    {
        if ($months < 1 || $quotas < 1) {
            throw new ConsortiumException('O grupo precisa de ao menos uma cota e uma assembleia.');
        }

        $today = $this->businessDate->today();
        $maximumDays = (int) config('consortium.first_assembly_maximum_days');
        $group = new ConsortiumGroup([
            'name' => $name,
            'credit_cents' => $creditCents,
            'months' => $months,
            'quota_count' => $quotas,
            'admin_fee_ppm' => config('consortium.admin_fee_ppm'),
            'reserve_ppm' => config('consortium.reserve_ppm'),
            'first_due_date' => $firstDueDate,
        ]);

        if ($firstDueDate->lessThan($today) || $group->assemblyDate(1)->greaterThan($today->addDays($maximumDays))) {
            throw new ConsortiumException("A primeira assembleia acontece em até {$maximumDays} dias, a partir de hoje.");
        }

        return DB::transaction(function () use ($group, $quotas): ConsortiumGroup {
            $group->save();
            $group->quotas()->createMany(array_map(fn (int $number): array => ['number' => $number], range(1, $quotas)));

            return $group;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Ocupa a cota livre de menor número e não cobra nada. $installments é o número de parcelas que a pessoa viu:
     * se uma assembleia aconteceu no meio, o plano mudou e ela precisa ler de novo.
     *
     * @throws WalletException
     */
    public function join(Wallet $wallet, ConsortiumGroup $group, int $installments): ConsortiumQuota
    {
        if (! $wallet->isOpen()) {
            throw new AccountNotOpenException("customer:{$wallet->id}");
        }

        return DB::transaction(function () use ($wallet, $group, $installments): ConsortiumQuota {
            $group = ConsortiumGroup::locked($group->id);
            $refusal = $this->refusal($wallet, $group);

            if (! is_null($refusal)) {
                throw new ConsortiumException($refusal);
            }

            if ($installments !== $group->months - $group->held_assemblies) {
                throw new ConsortiumException('Uma assembleia aconteceu enquanto você lia, e a parcela mudou. Confira de novo.');
            }

            $quota = $group->quotas()->whereNull('wallet_id')->firstOrFail();

            if (ConsortiumQuota::query()->whereKey($quota->id)->whereNull('wallet_id')->update(['wallet_id' => $wallet->id, 'joined_on' => $this->businessDate->today()]) !== 1) {
                throw new ConsortiumException('Esta cota acabou de ser ocupada. Tente de novo.');
            }

            foreach ($group->planForNewQuota() as $index => $parts) {
                $number = $group->nextAssembly() + $index;
                $quota->installments()->create([...$parts, 'number' => $number, 'due_date' => $group->dueDate($number)]);
            }

            Log::channel('banking')->info('[INFO] adesão ao consórcio', ['consortium_quota_id' => $quota->id, 'wallet_id' => $wallet->id]);

            return $quota->refresh();
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Serve ao botão e ao débito automático. Uma parcela já paga devolve o mesmo pagamento.
     *
     * @throws WalletException
     */
    public function pay(ConsortiumInstallment $installment): LedgerTransaction
    {
        $groupId = $installment->quota->consortium_group_id;

        return DB::transaction(function () use ($installment, $groupId): LedgerTransaction {
            $group = ConsortiumGroup::locked($groupId);
            $installment = ConsortiumInstallment::query()->with(['quota', 'payment'])->findOrFail($installment->id);

            if (! is_null($installment->consortium_bid_id)) {
                throw new ConsortiumException('Esta parcela já foi quitada pelo seu lance.');
            }

            if (! is_null($installment->payment)) {
                return $installment->payment;
            }

            if ($group->isClosed()) {
                throw new ConsortiumException('O grupo já encerrou, e esta versão não recebe parcela depois disso.');
            }

            if ($installment->number > $group->nextAssembly()) {
                throw new ConsortiumException('Esta parcela só pode ser paga depois da assembleia '.($installment->number - 1).'.');
            }

            $transaction = $this->ledger->post("consortium-installment:{$installment->id}:payment", 'consortium_installment', QuotaPlan::payment(
                "customer:{$installment->quota->wallet_id}", $group->id, $installment->parts(), "Parcela {$installment->number} da cota {$installment->quota->number}, {$group->name}",
            ));

            $updated = ConsortiumInstallment::query()->whereKey($installment->id)->whereNull('ledger_transaction_id')->update([
                'ledger_transaction_id' => $transaction->id,
                'paid_on' => $this->businessDate->today(),
            ]);

            if ($updated !== 1) {
                throw new ConsortiumException('Esta parcela mudou de situação agora há pouco. Abra a cota de novo.');
            }

            return $transaction;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Por que esta conta não entra no grupo agora. Nulo quando pode entrar. No dia do vencimento já não pode: o débito
     * automático desse dia pode ter rodado, e a cota nasceria em atraso, fora do sorteio.
     */
    public function refusal(Wallet $wallet, ConsortiumGroup $group): ?string
    {
        $number = $group->nextAssembly();
        $isPastEntry = $group->dueDate($number)->lessThanOrEqualTo($this->businessDate->today());

        return match (true) {
            $group->isClosed() => 'Este grupo já encerrou.',
            $group->quotas()->where('wallet_id', $wallet->id)->count() >= config('consortium.quotas_per_account') => 'Você já tem uma cota neste grupo.',
            $isPastEntry && $number === $group->months => 'As entradas neste grupo fecharam: a próxima assembleia é a última.',
            $isPastEntry => "As entradas deste mês fecharam no vencimento da parcela. Entre no grupo depois da assembleia de {$group->assemblyDate($number)->format('d/m/Y')}.",
            $group->quotas()->whereNull('wallet_id')->doesntExist() => 'Não há mais cota livre neste grupo.',
            default => null,
        };
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Consortium;

use App\Domain\Ledger\Posting;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Models\LedgerAccount;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use App\Services\Bank\BusinessDate;
use App\Services\Consortium\BidService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Ledger\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\WithHolders;

/**
 * O grupo dos testes: carta de R$ 1.200,00, taxa de 15% e reserva de 3%. Em 6 meses, a parcela é de R$ 236,00:
 * R$ 200,00 de fundo comum, R$ 6,00 de reserva e R$ 30,00 de taxa.
 */
trait WithConsortium
{
    use WithHolders;

    protected const int CREDIT = 120000;

    protected function startOn(string $date): void
    {
        $this->travelTo("{$date} 09:00:00");
        DB::table('bank_settings')->update(['last_run_date' => $date, 'day_offset' => 0]);
    }

    protected function openGroup(int $quotas = 6, int $months = 6, string $firstDueDate = '2027-01-14', string $name = 'Grupo de teste'): ConsortiumGroup
    {
        return app(ConsortiumService::class)->openGroup($name, self::CREDIT, $months, $quotas, CarbonImmutable::parse($firstDueDate));
    }

    protected function newWallet(int $cents = 1000000): Wallet
    {
        return $this->walletOf($this->holderWithAccount('Pessoa '.Str::random(5), $cents));
    }

    protected function join(ConsortiumGroup $group, ?Wallet $wallet = null): ConsortiumQuota
    {
        $group->refresh();

        return app(ConsortiumService::class)->join($wallet ?? $this->newWallet(), $group, $group->months - $group->held_assemblies);
    }

    /**
     * @return list<ConsortiumQuota>
     */
    protected function fill(ConsortiumGroup $group, int $people): array
    {
        return array_map(fn (): ConsortiumQuota => $this->join($group), range(1, $people));
    }

    protected function bid(ConsortiumQuota $quota, int $installments, ?string $key = null): ConsortiumBid
    {
        return app(BidService::class)->place($quota, $installments, $key ?? (string) Str::uuid());
    }

    /**
     * Vive os dias até a próxima assembleia do grupo, pela rotina de verdade.
     */
    protected function untilNextAssembly(ConsortiumGroup $group): void
    {
        $group->refresh();
        $businessDate = app(BusinessDate::class);
        $businessDate->advance((int) $businessDate->today()->diffInDays($group->assemblyDate($group->nextAssembly())));
        $this->artisan('bank:run-day')->assertExitCode(0);
        $group->refresh();
    }

    protected function passDays(int $days): void
    {
        app(BusinessDate::class)->advance($days);
        $this->artisan('bank:run-day')->assertExitCode(0);
    }

    protected function installment(ConsortiumQuota $quota, int $number): ConsortiumInstallment
    {
        return ConsortiumInstallment::query()->where('consortium_quota_id', $quota->id)->where('number', $number)->sole();
    }

    protected function balanceOf(string $code): int
    {
        return (int) LedgerAccount::query()->where('code', $code)->value('balance_cents');
    }

    protected function setBalance(ConsortiumQuota $quota, int $cents): void
    {
        $code = "customer:{$quota->wallet_id}";
        $difference = $cents - $this->balanceOf($code);

        if ($difference === 0) {
            return;
        }

        [$from, $to] = $difference > 0 ? ['settlement', $code] : [$code, 'settlement'];
        app(LedgerService::class)->post((string) Str::uuid(), 'adjustment', (new Posting)->debit($from, abs($difference), 'Ajuste')->credit($to, abs($difference), 'Ajuste'));
    }

    /**
     * @return array<string, int>
     */
    protected function legsOf(string $key): array
    {
        return LedgerTransaction::query()->where('idempotency_key', $key)->sole()->entries()->with('account')->get()
            ->mapWithKeys(fn ($entry): array => [$entry->account->code => $entry->amount_cents])->sortKeys()->all();
    }
}

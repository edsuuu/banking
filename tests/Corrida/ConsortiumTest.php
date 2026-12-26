<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Domain\Consortium\BidStatus;
use App\Models\ConsortiumAssembly;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumQuota;
use App\Models\LedgerAccount;
use App\Models\LedgerTransaction;
use App\Services\Consortium\ConsortiumService;
use Illuminate\Support\Facades\DB;
use Tests\Corrida\Scenarios\Consortium\HoldAssembly;
use Tests\Corrida\Scenarios\Consortium\JoinGroup;
use Tests\Corrida\Scenarios\Consortium\PayInstallment;
use Tests\Corrida\Scenarios\Consortium\PlaceBid;
use Tests\Feature\Consortium\WithConsortium;

final class ConsortiumTest extends RaceTestCase
{
    use WithConsortium;

    private const int PROCESSES = 20;

    public function test_twenty_people_want_the_last_quota_and_one_takes_it(): void
    {
        $group = $this->openGroup(1, firstDueDate: today()->addDays(20)->toDateString());
        $wallets = array_map(fn (): int => $this->newWallet()->id, range(1, self::PROCESSES));

        $outcomes = $this->outcomes($this->race(JoinGroup::class, self::PROCESSES, ['group_id' => $group->id, 'wallet_ids' => $wallets]));

        $this->assertEquals(['entrou' => 1, 'recusado' => self::PROCESSES - 1], $outcomes);
        $this->assertSame(6, $group->quotas()->sole()->installments()->count());
    }

    public function test_the_same_person_joining_twenty_times_has_one_quota(): void
    {
        $group = $this->openGroup(30, firstDueDate: today()->addDays(20)->toDateString());

        $outcomes = $this->outcomes($this->race(JoinGroup::class, self::PROCESSES, ['group_id' => $group->id, 'wallet_ids' => [$this->newWallet()->id]]));

        $this->assertSame([1, 1], [$outcomes['entrou'], $group->quotas()->whereNotNull('wallet_id')->count()]);
    }

    /**
     * Dez pagam a mesma parcela de uma cota e dez a de outra: o fundo comum é a conta que todos disputam.
     */
    public function test_each_installment_is_paid_once_by_twenty_processes(): void
    {
        $group = $this->groupDueToday(2);
        $installments = array_map(fn (ConsortiumQuota $quota): int => $this->installment($quota, 1)->id, $group->quotas->all());

        $outcomes = $this->outcomes($this->race(PayInstallment::class, self::PROCESSES, ['installment_ids' => $installments]));

        $this->assertSame([10, 10], array_values($outcomes));
        $this->assertSame([2, 40000], [LedgerTransaction::query()->where('kind', 'consortium_installment')->count(), $group->fundCents()]);
        $this->assertLedgerCloses();
    }

    public function test_twenty_bids_of_the_same_quota_hold_the_money_once(): void
    {
        $quota = $this->join($this->openGroup(firstDueDate: today()->addDays(20)->toDateString()));

        $outcomes = $this->outcomes($this->race(PlaceBid::class, self::PROCESSES, [
            'quota_id' => $quota->id,
            'keys' => array_map(fn (int $index): string => "lance-{$index}", range(1, self::PROCESSES)),
        ]));

        $this->assertEquals(['retido' => 1, 'recusado' => self::PROCESSES - 1], $outcomes);
        $this->assertSame([1, 23600], [ConsortiumBid::query()->count(), $this->balanceOf("held:{$quota->wallet_id}")]);
        $this->assertLedgerCloses();
    }

    public function test_the_assembly_of_the_month_happens_once_in_twenty_processes(): void
    {
        $group = $this->groupDueToday(6);
        $this->payAll($group);

        $outcomes = $this->outcomes($this->race(HoldAssembly::class, self::PROCESSES, ['group_id' => $group->id, 'cancel_bid_id' => null]));

        $this->assertEquals(['realizada' => 1, 'já feita' => self::PROCESSES - 1], $outcomes);
        $this->assertSame([1, 1, 0], [ConsortiumAssembly::query()->count(), $group->quotas()->whereNotNull('contemplated_assembly')->count(), $group->fundCents()]);
        $this->assertLedgerCloses();
    }

    /**
     * Os lances perdidos voltam na ordem em que foram dados, e o primeiro cliente é o último da fila.
     */
    public function test_the_assembly_waits_for_the_first_customer_without_holding_another_account(): void
    {
        $group = $this->groupDueToday(6, bids: [1, 0]);
        $this->payAll($group);

        $result = $this->waitingFor("customer:{$group->quotas->min('wallet_id')}", HoldAssembly::class, ['group_id' => $group->id, 'cancel_bid_id' => null]);

        $this->assertSame(['outcome' => 'realizada'], $result);
        $this->assertSame(2, ConsortiumBid::query()->where('status', BidStatus::Lost)->count());
        $this->assertLedgerCloses();
    }

    /**
     * As contas do banco nascem entre as dos clientes. Se a trava dos clientes percorrer a tabela, a assembleia para numa
     * conta que não usa, segurando as dos clientes.
     */
    public function test_the_assembly_does_not_wait_for_a_bank_account_it_does_not_use(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('O SQLite aceita uma escrita por vez: não há ordem de trava para conferir.');
        }

        $group = $this->groupDueToday(6);
        $this->payAll($group);

        $results = DB::transaction(function () use ($group): array {
            LedgerAccount::query()->where('code', 'loans_receivable')->lockForUpdate()->sole();

            return $this->race(HoldAssembly::class, 1, ['group_id' => $group->id, 'cancel_bid_id' => null]);
        });

        $this->assertSame(['realizada' => 1], $this->outcomes($results));
        $this->assertLedgerCloses();
    }

    /**
     * O lance ou é cancelado ou vence, nunca os dois: o dinheiro sai da retenção uma vez.
     */
    public function test_cancelling_a_bid_during_the_assembly_moves_the_money_once(): void
    {
        $group = $this->groupDueToday(5, bids: [0]);
        $this->payAll($group);
        $bid = ConsortiumBid::query()->sole();

        $this->race(HoldAssembly::class, self::PROCESSES, ['group_id' => $group->id, 'cancel_bid_id' => $bid->id]);

        $status = $bid->refresh()->status;
        $this->assertContains($status, [BidStatus::Won, BidStatus::Cancelled]);
        $this->assertSame($status === BidStatus::Won ? 1 : 0, $group->quotas()->whereNotNull('contemplated_assembly')->count());
        $this->assertSame(0, $this->balanceOf("held:{$bid->quota->wallet_id}"));
        $this->assertSame(1, LedgerTransaction::query()->whereIn('kind', ['consortium_bid_release', 'consortium_bid_settlement'])->count());
        $this->assertLedgerCloses();
    }

    /**
     * Os processos da corrida usam o relógio real, então quem muda de data é o grupo: a parcela 1 já venceu e
     * a assembleia pode acontecer.
     *
     * @param  list<int>  $bids  posição de quem dá lance, na ordem
     */
    private function groupDueToday(int $people, array $bids = []): ConsortiumGroup
    {
        $group = $this->openGroup(max(6, $people), firstDueDate: today()->addDays(20)->toDateString());
        $quotas = $this->fill($group, $people);

        foreach ($bids as $position) {
            $this->bid($quotas[$position], 1);
        }

        DB::table('consortium_groups')->update(['first_due_date' => today()->subDays(5)]);

        return $group->refresh()->load(['quotas' => fn ($query) => $query->whereNotNull('wallet_id')]);
    }

    private function payAll(ConsortiumGroup $group): void
    {
        foreach ($group->quotas as $quota) {
            app(ConsortiumService::class)->pay($this->installment($quota, 1));
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Consortium;

use App\Domain\Consortium\BidStatus;
use App\Exceptions\Consortium\ConsortiumException;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumQuota;
use App\Services\Consortium\ConsortiumService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 12 cotas, 6 meses e carta de R$ 1.200,00: entram duas cartas por mês. O sorteio muda a cada execução, e as contas
 * do fim não podem depender dele. Quem paga tudo e recebe carta e rateio só perde a taxa de R$ 180,00.
 */
final class GroupUntilTheEndTest extends TestCase
{
    use RefreshDatabase;
    use WithConsortium;

    private const int START = 1000000;

    private const int PAID_IN_FULL = 141600;

    private ConsortiumGroup $group;

    /** @var list<ConsortiumQuota> */
    private array $quotas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2026-12-23');
        $this->group = $this->openGroup(12);
        $this->quotas = $this->fill($this->group, 12);
    }

    /**
     * Dois lances por mês: o sorteio só pode levar um dos dois, então um sempre vence.
     */
    public function test_with_a_bid_every_month(): void
    {
        foreach (range(1, 5) as $month) {
            foreach ($this->group->quotas()->whereNull('contemplated_assembly')->limit(2)->get() as $quota) {
                $this->bid($quota, 1);
            }

            $this->live(1);
        }

        $this->live(1);

        $this->assertSame([5, 5], [ConsortiumBid::query()->where('status', BidStatus::Won)->count(), ConsortiumBid::query()->where('status', BidStatus::Lost)->count()]);
        $this->assertEveryoneOnlyPaidTheFee();
    }

    public function test_without_any_bid(): void
    {
        $this->live(6);

        $this->assertSame([2, 4, 6, 8, 10, 12], $this->contemplatedUntilEachAssembly());
        $this->assertEveryoneOnlyPaidTheFee();
    }

    /**
     * Pagou duas parcelas: volta R$ 400,00. A reserva de R$ 408,00 se divide por 11, e o centavo que sobra fica com
     * a cota de menor número.
     */
    public function test_with_one_that_stops_paying_before_being_contemplated(): void
    {
        $this->live(2);
        $late = $this->waiting();
        $this->setBalance($late, 0);
        $this->live(4);

        $late->refresh();
        $this->assertSame([false, true, 40000, null], [$late->isContemplated(), $late->isExcluded(), $late->refund_cents, $late->reserve_share_cents]);
        $this->assertSame(40000, $this->balanceOf("customer:{$late->wallet_id}"));
        $this->assertSame([12, 0, 0, 0], [$this->group->quotas()->whereNotNull('contemplated_assembly')->count() + 1, $this->group->fundCents(), $this->group->reserveCents(), $this->group->advanceCents()]);

        foreach ($this->paying($late) as $index => $quota) {
            $share = $index === 0 ? 3710 : 3709;
            $this->assertSame([$share, self::START - self::PAID_IN_FULL + self::CREDIT + $share], [$quota->reserve_share_cents, $this->balanceOf("customer:{$quota->wallet_id}")]);
        }

        $this->artisan('bank:audit')->assertExitCode(0);
    }

    /**
     * Recebeu a carta e deixou R$ 800,00 de fundo comum sem pagar: a reserva cobre R$ 408,00 e o banco adianta o resto.
     */
    public function test_with_one_that_stops_paying_after_being_contemplated(): void
    {
        $this->live(2);
        $debtor = $this->contemplated();
        $this->setBalance($debtor, 0);
        $this->live(4);

        $assembly = $this->group->assemblies()->where('number', 6)->sole();
        $this->assertSame([40800, 39200], [$assembly->reserve_used_cents, $assembly->advance_cents]);
        $this->assertSame([0, 0, 39200], [$this->group->fundCents(), $this->group->reserveCents(), $this->group->advanceCents()]);
        $this->assertSame(12, $this->group->quotas()->whereNotNull('contemplated_assembly')->count());
        $this->assertSame([false, null, 0], [$debtor->refresh()->isExcluded(), $debtor->reserve_share_cents, $this->balanceOf("customer:{$debtor->wallet_id}")]);

        foreach ($this->paying($debtor) as $quota) {
            $this->assertSame([null, self::START - self::PAID_IN_FULL + self::CREDIT], [$quota->reserve_share_cents, $this->balanceOf("customer:{$quota->wallet_id}")]);
        }

        $this->setBalance($debtor, self::START);
        $this->assertThrows(fn () => app(ConsortiumService::class)->pay($this->installment($debtor, 3)), ConsortiumException::class);
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_a_small_gap_is_covered_by_the_reserve_and_the_rest_is_shared(): void
    {
        $this->live(5);
        $debtor = $this->contemplated();
        $this->setBalance($debtor, 0);
        $this->live(1);

        $this->assertSame([0, 0, 0], [$this->group->fundCents(), $this->group->reserveCents(), $this->group->advanceCents()]);
        $this->assertSame([2060, ...array_fill(0, 10, 2054)], array_map(fn (ConsortiumQuota $quota): ?int => $quota->reserve_share_cents, $this->paying($debtor)));
    }

    /**
     * A reserva só completa carta de sorteio. Restituição que o fundo não cobre sai do adiantamento do banco, e sem
     * ninguém em dia a reserva fica onde está.
     */
    public function test_the_reserve_never_pays_a_refund(): void
    {
        $group = $this->openGroup(2, 2, '2027-01-14', 'Dois meses');
        $quotas = $this->fill($group, 2);
        $this->untilNextAssembly($group);

        foreach ($quotas as $quota) {
            $this->setBalance($quota, 0);
        }

        $this->untilNextAssembly($group);

        $this->assertTrue($group->isClosed());
        $this->assertSame([0, 3600, 60000], [$group->fundCents(), $group->reserveCents(), $group->advanceCents()]);
        $this->assertSame([60000], $group->quotas()->whereNotNull('refund_cents')->pluck('refund_cents')->all());
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_who_joined_in_the_middle_is_also_contemplated(): void
    {
        $group = $this->openGroup(12, 6, '2027-01-14', 'Entrada no meio');
        $this->fill($group, 8);
        $this->untilNextAssembly($group);
        $this->untilNextAssembly($group);
        $this->fill($group, 4);

        while (! $group->isClosed()) {
            $this->untilNextAssembly($group);
        }

        $this->assertSame([12, 0, 0, 0], [$group->quotas()->whereNotNull('contemplated_assembly')->count(), $group->fundCents(), $group->reserveCents(), $group->advanceCents()]);
        $this->assertSame([3600], $group->quotas()->distinct()->reorder()->pluck('reserve_share_cents')->all());
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    private function live(int $months): void
    {
        foreach (range(1, $months) as $month) {
            $this->untilNextAssembly($this->group);
        }
    }

    private function waiting(): ConsortiumQuota
    {
        return $this->group->quotas()->whereNull('contemplated_assembly')->firstOrFail();
    }

    private function contemplated(): ConsortiumQuota
    {
        return $this->group->quotas()->whereNotNull('contemplated_assembly')->firstOrFail();
    }

    /**
     * @return list<ConsortiumQuota>
     */
    private function paying(ConsortiumQuota $except): array
    {
        return array_values($this->group->quotas()->whereKeyNot($except->id)->get()->all());
    }

    /**
     * @return list<int>
     */
    private function contemplatedUntilEachAssembly(): array
    {
        return array_map(fn (int $number): int => $this->group->quotas()->where('contemplated_assembly', '<=', $number)->count(), range(1, 6));
    }

    private function assertEveryoneOnlyPaidTheFee(): void
    {
        $this->assertTrue($this->group->isClosed());
        $this->assertSame([0, 0, 0], [$this->group->fundCents(), $this->group->reserveCents(), $this->group->advanceCents()]);
        $this->assertSame(12 * 18000, $this->balanceOf('admin_fee_income'));

        foreach ($this->quotas as $quota) {
            $this->assertSame([true, 3600, self::START - 18000], [$quota->refresh()->isContemplated(), $quota->reserve_share_cents, $this->balanceOf("customer:{$quota->wallet_id}")]);
        }

        $this->artisan('bank:audit')->assertExitCode(0);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Consortium;

use App\Domain\Consortium\AssemblyDraw;
use App\Domain\Consortium\BidStatus;
use App\Domain\Consortium\ContemplationForm;
use App\Domain\Money;
use App\Models\ConsortiumAssembly;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumQuota;
use App\Models\LedgerTransaction;
use App\Services\Consortium\AssemblyService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class AssemblyServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithConsortium;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2026-12-23');
    }

    public function test_with_the_fund_covering_one_letter_the_first_of_the_draw_receives_it(): void
    {
        $group = $this->openGroup();
        $this->fill($group, 6);
        $this->untilNextAssembly($group);

        $assembly = $this->assembly($group, 1);
        $this->assertSame(AssemblyDraw::order($assembly->seed, range(1, 6)), $assembly->draw_order);
        $this->assertSame(['2027-01-15', 6, 0, 0, 120000, 3600, 0, 3600], [
            $assembly->held_on->toDateString(), $assembly->current_count, $assembly->overdue_count, $assembly->contemplated_count,
            $assembly->fund_before_cents, $assembly->reserve_before_cents, $assembly->fund_after_cents, $assembly->reserve_after_cents,
        ]);

        $winner = $this->contemplated($group)->sole();
        $this->assertSame([$assembly->draw_order[0], 1, ContemplationForm::Draw], [$winner->number, $winner->contemplated_assembly, $winner->contemplation_form]);
        $this->assertSame(["consortium_fund:{$group->id}" => -120000, "customer:{$winner->wallet_id}" => 120000], $this->legsOf("assembly:{$group->id}:1:carta:{$winner->id}"));
        $this->assertSame(1000000 - 23600 + 120000, $this->balanceOf("customer:{$winner->wallet_id}"));

        $this->untilNextAssembly($group);
        $this->assertTrue($this->installment($winner, 2)->isPaid());
        $this->assertNotContains($winner->number, $this->assembly($group, 2)->draw_order);
    }

    public function test_the_same_assembly_asked_twice_contemplates_once(): void
    {
        $group = $this->openGroup();
        $this->fill($group, 6);
        $this->untilNextAssembly($group);

        $this->assertNull(app(AssemblyService::class)->hold($group));
        $this->artisan('bank:run-day')->assertExitCode(0);
        $this->assertSame([1, 1], [$this->contemplated($group)->count(), ConsortiumAssembly::query()->count()]);
    }

    public function test_a_fund_that_does_not_cover_the_letter_contemplates_nobody_and_carries_over(): void
    {
        $group = $this->openGroup();
        $this->fill($group, 4);
        $this->untilNextAssembly($group);

        $this->assertSame([0, 80000], [$this->contemplated($group)->count(), $this->assembly($group, 1)->fund_after_cents]);

        $this->untilNextAssembly($group);
        $this->assertSame([1, 160000, 40000], [$this->contemplated($group)->count(), $this->assembly($group, 2)->fund_before_cents, $group->fundCents()]);
    }

    public function test_the_fund_keeps_contemplating_in_the_order_of_the_draw_while_it_covers(): void
    {
        $group = $this->openGroup(18);
        $this->fill($group, 18);
        $this->untilNextAssembly($group);

        $order = $this->assembly($group, 1)->draw_order;
        $winners = $this->contemplated($group)->pluck('contemplation_form', 'number');
        $this->assertEqualsCanonicalizing(array_slice($order, 0, 3), $winners->keys()->all());
        $this->assertSame([ContemplationForm::Draw, ContemplationForm::Additional, ContemplationForm::Additional], array_map(fn (int $number): ?ContemplationForm => $winners[$number], array_slice($order, 0, 3)));
        $this->assertSame(0, $group->fundCents());
    }

    public function test_a_late_quota_is_out_and_the_minutes_say_so(): void
    {
        $group = $this->openGroup(7);
        $quotas = $this->fill($group, 6);
        $late = $this->join($group, $this->newWallet(0));
        $this->untilNextAssembly($group);

        $assembly = $this->assembly($group, 1);
        $this->assertSame([[7], 6, 1], [$assembly->disqualified, $assembly->current_count, $assembly->overdue_count]);
        $this->assertNotContains($late->number, $assembly->draw_order);
        $this->assertCount(6, $quotas);
    }

    public function test_the_winning_bid_pays_the_last_installments_split_like_them(): void
    {
        $group = $this->openGroup();
        $quotas = $this->fill($group, 5);
        $bid = $this->bid($quotas[2], 2);
        $loser = $this->bid($quotas[0], 1);
        $this->untilNextAssembly($group);

        $winner = $quotas[2]->refresh();
        $this->assertSame([BidStatus::Won, BidStatus::Lost], [$bid->refresh()->status, $loser->refresh()->status]);
        $this->assertSame([1, ContemplationForm::Bid], [$winner->contemplated_assembly, $winner->contemplation_form]);
        $this->assertSame(
            ['admin_fee_income' => 6000, "consortium_fund:{$group->id}" => 40000, "consortium_reserve:{$group->id}" => 1200, "held:{$winner->wallet_id}" => -47200],
            $this->legsOf("consortium-bid:{$bid->id}:settlement"),
        );
        $this->assertSame([1, 5, 6], $winner->installments->filter->isPaid()->pluck('number')->all());
        $this->assertSame([5 * 20000 + 40000 - 120000, 0, 0], [$group->fundCents(), $this->balanceOf("held:{$winner->wallet_id}"), $this->balanceOf("held:{$quotas[0]->wallet_id}")]);
        $this->assertSame(1000000 - 23600, $this->balanceOf("customer:{$quotas[0]->wallet_id}"));
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_a_tie_goes_to_the_quota_drawn_first(): void
    {
        $group = $this->openGroup();
        $quotas = $this->fill($group, 5);

        foreach ($quotas as $quota) {
            $this->bid($quota, 1);
        }

        $this->untilNextAssembly($group);

        $this->assertSame([$this->assembly($group, 1)->draw_order[0]], $this->contemplated($group)->pluck('number')->all());
        $this->assertSame(ContemplationForm::Bid, $this->contemplated($group)->sole()->contemplation_form);
    }

    public function test_a_bid_that_does_not_complete_the_letter_goes_back(): void
    {
        $group = $this->openGroup();
        $quotas = $this->fill($group, 4);
        $bid = $this->bid($quotas[0], 1);
        $this->untilNextAssembly($group);

        $this->assertSame([BidStatus::Lost, 0], [$bid->refresh()->status, $this->contemplated($group)->count()]);
        $this->assertSame(1000000 - 23600, $this->balanceOf("customer:{$quotas[0]->wallet_id}"));
    }

    public function test_the_bid_of_who_was_drawn_or_is_late_goes_back(): void
    {
        $group = $this->openGroup(7);
        $quotas = $this->fill($group, 6);
        $late = $this->join($group, $this->newWallet(23600));

        foreach ([...$quotas, $late] as $quota) {
            $this->bid($quota, 1);
        }

        $this->untilNextAssembly($group);

        $drawn = $this->contemplated($group)->where('contemplation_form', ContemplationForm::Draw)->sole();
        $this->assertSame(BidStatus::Lost, $drawn->bids->sole()->status);
        $this->assertSame([BidStatus::Lost, 23600, 0], [$late->bids()->sole()->status, $this->balanceOf("customer:{$late->wallet_id}"), $this->balanceOf("held:{$late->wallet_id}")]);
        $this->assertFalse($this->installment($drawn, 6)->isPaid());
    }

    public function test_a_group_without_anyone_still_closes(): void
    {
        $group = $this->openGroup(months: 1);
        $this->untilNextAssembly($group);

        $this->assertSame([true, [], 0], [$group->isClosed(), $this->assembly($group, 1)->draw_order, LedgerTransaction::query()->count()]);
        $this->assertNull(app(AssemblyService::class)->hold($group));
    }

    public function test_a_group_whose_assembly_fails_does_not_stop_the_others_and_tries_again_the_next_day(): void
    {
        [$stuck, $other] = [$this->openGroup(1, 1, name: 'Preso'), $this->openGroup(1, 1, name: 'Outro')];
        [$rich] = [$this->join($stuck), $this->join($other)];
        $this->passDays(22);
        $this->setBalance($rich, Money::MAX_CENTS);
        config(['logging.channels.banking' => config('logging.channels.null')]);
        Log::forgetChannel('banking');
        $errors = [];
        Event::listen(function (MessageLogged $log) use (&$errors): void {
            if ($log->level === 'error') {
                $errors[] = $log->context['consortium_group_id'] ?? null;
            }
        });
        $this->passDays(1);

        $this->assertSame([$stuck->id], $errors);
        $this->assertSame([0, 1], [$stuck->refresh()->held_assemblies, $other->refresh()->held_assemblies]);
        $this->assertSame([false, true, 120000], [$stuck->isClosed(), $other->isClosed(), $stuck->fundCents()]);
        $this->assertDatabaseHas('bank_settings', ['last_run_date' => '2027-01-15']);
        $this->artisan('bank:audit')->assertExitCode(0);

        $this->setBalance($rich, 0);
        $this->passDays(1);

        $this->assertSame([true, 0, 123600], [$stuck->refresh()->isClosed(), $stuck->fundCents(), $this->balanceOf("customer:{$rich->wallet_id}")]);
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    private function assembly(ConsortiumGroup $group, int $number): ConsortiumAssembly
    {
        return $group->assemblies()->where('number', $number)->sole();
    }

    /**
     * @return Collection<int, ConsortiumQuota>
     */
    private function contemplated(ConsortiumGroup $group): Collection
    {
        return $group->quotas()->whereNotNull('contemplated_assembly')->with('bids')->get();
    }
}

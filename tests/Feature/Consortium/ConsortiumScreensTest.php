<?php

declare(strict_types=1);

namespace Tests\Feature\Consortium;

use App\Domain\Consortium\BidStatus;
use App\Domain\Money;
use App\Livewire\Consortium\GroupShow;
use App\Livewire\Consortium\HoldAssembly;
use App\Livewire\Consortium\QuotaShow;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumQuota;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class ConsortiumScreensTest extends TestCase
{
    use RefreshDatabase;
    use WithConsortium;

    private User $marina;

    private Wallet $wallet;

    private ConsortiumGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2026-12-23');
        $this->marina = $this->holderWithAccount('Marina Rocha', 100000);
        $this->wallet = $this->walletOf($this->marina);
        $this->group = $this->openGroup();
        $this->actingAs($this->marina);
    }

    public function test_the_list_shows_what_each_group_costs_and_the_free_quotas(): void
    {
        $this->join($this->group);

        $this->get('/consorcio')->assertOk()
            ->assertSee(['Grupo de teste', 'R$ 1.200,00', '6 meses', '15,00%', '3,00%', '5 de 6'])
            ->assertDontSee('Suas cotas');

        $quota = $this->join($this->group, $this->wallet);
        $this->get('/consorcio')->assertSee(['Suas cotas', route('consortium.quota', $quota->id)], false);
    }

    public function test_an_empty_list_explains_itself(): void
    {
        $this->group->quotas()->delete();
        $this->group->delete();

        $this->get('/consorcio')->assertOk()->assertSee('Nenhum grupo aberto');
    }

    public function test_the_group_shows_the_whole_cost_before_the_button(): void
    {
        Livewire::test(GroupShow::class, ['group' => (string) $this->group->id])->assertSee([
            'R$ 236,00', 'R$ 200,00', '16,67%', 'R$ 6,00', '0,50%', 'R$ 30,00', '2,50%', 'R$ 1.416,00', '14/01/2027', '15/01/2027',
            'Nada é cobrado agora', 'não são reajustados', 'não avalia', 'Entrar no grupo',
        ]);
    }

    public function test_joining_happens_once_and_opens_the_quota(): void
    {
        $screen = Livewire::test(GroupShow::class, ['group' => (string) $this->group->id]);
        $screen->call('join')->assertHasNoErrors()->assertRedirect(route('consortium.quota', ConsortiumQuota::query()->whereNotNull('wallet_id')->sole()));
        $screen->call('join')->assertHasErrors('join')->assertSee('Abrir minha cota');

        $this->assertSame(1, ConsortiumQuota::query()->where('wallet_id', $this->wallet->id)->count());
    }

    public function test_an_assembly_during_the_reading_asks_for_another_look(): void
    {
        $screen = Livewire::test(GroupShow::class, ['group' => (string) $this->group->id]);
        $this->untilNextAssembly($this->group);

        $screen->call('join')->assertHasErrors('join')->assertSee(['Confira de novo', 'R$ 283,20']);
        $screen->call('join')->assertHasNoErrors();
    }

    public function test_who_arrives_on_the_due_date_joins_after_the_assembly_and_has_the_installment_debited(): void
    {
        $this->passDays(22);
        $screen = Livewire::test(GroupShow::class, ['group' => (string) $this->group->id])->assertSee('depois da assembleia de 15/01/2027')->assertDontSee('Entrando...');
        $screen->call('join')->assertHasErrors('join');
        $this->assertSame(0, ConsortiumQuota::query()->whereNotNull('wallet_id')->count());

        $this->passDays(1);
        Livewire::test(GroupShow::class, ['group' => (string) $this->group->id])->call('join')->assertHasNoErrors();
        $quota = ConsortiumQuota::query()->where('wallet_id', $this->wallet->id)->sole();
        $this->untilNextAssembly($this->group);

        $this->assertSame('2027-02-15', $this->installment($quota, 2)->paid_on?->toDateString());
        $this->assertSame([$quota->number], $this->group->assemblies()->where('number', 2)->sole()->draw_order);
    }

    public function test_the_quota_pays_the_installment_and_shows_where_it_goes(): void
    {
        $quota = $this->join($this->group, $this->wallet);

        $screen = $this->quotaScreen($quota)->assertSee(['Cota 1', 'R$ 236,00', '16,67%', '15/01/2027', '0 de 6']);
        $screen->call('pay', 1)->assertHasNoErrors()->assertSee(['Parcela 1 paga', '1 de 6']);
        $screen->call('pay', 1);
        $screen->call('pay', 2)->assertHasErrors('payment.2');
        $screen->call('pay', 99)->assertNotFound();

        $this->assertSame(100000 - 23600, $this->balanceOf("customer:{$this->wallet->id}"));
    }

    public function test_a_late_quota_reads_the_consequence_and_pays_without_balance_with_a_reason(): void
    {
        $quota = $this->join($this->group, $this->wallet);
        $this->setBalance($quota, 0);
        $this->untilNextAssembly($this->group);

        $this->quotaScreen($quota)
            ->assertSee(['14/01/2027', 'só deixa de concorrer', 'não cobra multa nem juros', 'três vencimentos', 'Pague a parcela vencida'])
            ->call('pay', 1)->assertHasErrors('payment.1')->assertSee('Saldo insuficiente');
    }

    public function test_the_bid_shows_the_value_holds_it_and_can_be_cancelled(): void
    {
        $quota = $this->join($this->group, $this->wallet);

        $screen = $this->quotaScreen($quota)->assertSee('Não há lance embutido')
            ->set('installments', '3')->assertSee(['R$ 708,00', '59,00%'])
            ->call('bid')->assertHasNoErrors()->assertSee(['Lance retido', 'R$ 708,00', 'Cancelar lance']);
        $this->assertSame(70800, $this->balanceOf("held:{$this->wallet->id}"));

        $screen->call('bid')->assertHasErrors('installments');
        $screen->call('cancelBid')->assertHasNoErrors()->assertSee('Lance cancelado');
        $screen->call('cancelBid');
        $this->assertSame([0, 100000, 1], [$this->balanceOf("held:{$this->wallet->id}"), $this->balanceOf("customer:{$this->wallet->id}"), ConsortiumBid::query()->count()]);

        $screen->set('installments', '2')->call('bid')->assertHasNoErrors();
        $this->assertSame(47200, $this->balanceOf("held:{$this->wallet->id}"));
    }

    #[TestWith([''])]
    #[TestWith(['duas'])]
    #[TestWith(['0'])]
    #[TestWith(['6'])]
    #[TestWith(['-1'])]
    #[TestWith(['99999999999999999999'])]
    public function test_a_bid_out_of_range_explains_the_field(string $installments): void
    {
        $this->quotaScreen($this->join($this->group, $this->wallet))
            ->set('installments', $installments)->call('bid')->assertHasErrors('installments')->assertSee(['de 1 a 5', 'Escolha de 1 a 5 parcelas'])->assertDontSee('Paga a');

        $this->assertSame(0, ConsortiumBid::query()->count());
    }

    public function test_the_simulator_holds_the_assembly_and_opens_the_minutes(): void
    {
        $quota = $this->join($this->group, $this->wallet);
        $this->fill($this->group, 5);

        Livewire::test(HoldAssembly::class, ['group' => $this->group->id])
            ->assertSee('15/01/2027')
            ->call('hold')->assertHasNoErrors()
            ->assertRedirect(route('consortium.assembly', [$this->group->id, 1]));

        $assembly = $this->group->assemblies()->sole();
        $this->get(route('consortium.assembly', [$this->group->id, 1]))->assertOk()
            ->assertSee(['Assembleia 1', $assembly->seed, 'R$ 1.200,00', "Cota {$assembly->draw_order[0]}", 'SHA-256'])
            ->assertDontSee('Pessoa ');
        $this->assertTrue($this->installment($quota, 1)->isPaid());
    }

    public function test_a_second_click_on_an_old_screen_does_not_live_another_month(): void
    {
        $this->fill($this->group, 1);
        $screen = Livewire::test(HoldAssembly::class, ['group' => $this->group->id]);
        $this->untilNextAssembly($this->group);

        $screen->call('hold')->assertRedirect(route('consortium.assembly', [$this->group->id, 1]));
        $this->assertSame(1, $this->group->refresh()->held_assemblies);
    }

    public function test_the_button_says_what_to_do_when_the_assembly_fails(): void
    {
        $group = $this->openGroup(1, 1, name: 'Preso');
        $quota = $this->join($group);
        $this->passDays(22);
        $this->setBalance($quota, Money::MAX_CENTS);

        Livewire::test(HoldAssembly::class, ['group' => $group->id])
            ->call('hold')->assertHasErrors('hold')->assertNoRedirect()->assertSee('avance um dia');
        $this->assertSame(0, $group->refresh()->held_assemblies);
    }

    public function test_without_the_simulator_the_action_does_not_exist(): void
    {
        config(['banking.simulator' => false]);
        $this->fill($this->group, 6);

        $this->get("/consorcio/grupos/{$this->group->id}")->assertOk()->assertDontSee('Realizar assembleia');
        Livewire::test(HoldAssembly::class, ['group' => $this->group->id])->call('hold')->assertNotFound();
        $this->assertSame(0, $this->group->refresh()->held_assemblies);
    }

    public function test_the_quota_of_someone_else_does_not_exist(): void
    {
        $quota = $this->join($this->group);

        $this->get("/consorcio/cotas/{$quota->id}")->assertNotFound();
        $this->get('/consorcio/cotas/999999')->assertNotFound();
        $this->get('/consorcio/grupos/999999')->assertNotFound();
        $this->get("/consorcio/grupos/{$this->group->id}/assembleias/1")->assertNotFound();
        $this->get('/consorcio/cotas/99999999999999999999999')->assertNotFound();
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $this->quotaScreen($this->join($this->group, $this->wallet))->set('quotaId', $quota->id);
    }

    public function test_the_winner_reads_about_the_letter(): void
    {
        $quota = $this->join($this->group, $this->wallet);
        $this->fill($this->group, 4);
        $bid = $this->bid($quota, 3);
        $this->untilNextAssembly($this->group);

        $this->assertSame(BidStatus::Won, $bid->refresh()->status);
        $this->quotaScreen($quota)->assertSee(['Contemplada na assembleia 1', 'a carta cai na conta na hora', '180 dias', 'Venceu', 'quitada pelo lance'])->assertDontSee('Dar lance');

        $this->setBalance($quota, 0);
        $this->untilNextAssembly($this->group);
        $this->quotaScreen($quota)->assertSee('as parcelas continuam devidas')->assertDontSee('só deixa de concorrer');
        $this->get(route('consortium.assembly', [$this->group->id, 1]))->assertSee(['R$ 708,00', '59,00%', 'Venceu']);
    }

    public function test_the_closed_group_tells_who_got_what(): void
    {
        $this->fill($this->group, 5);
        $this->untilNextAssembly($this->group);
        $this->untilNextAssembly($this->group);
        $late = $this->group->quotas()->whereNotNull('wallet_id')->whereNull('contemplated_assembly')->firstOrFail();
        $this->setBalance($late, 0);

        while (! $this->group->isClosed()) {
            $this->untilNextAssembly($this->group);
        }

        $this->actingAs(User::query()->where('business_id', Wallet::query()->findOrFail($late->wallet_id)->business_id)->sole());
        $this->quotaScreen($late)->assertSee(['Restituição', 'R$ 400,00', 'taxa e a reserva não voltam', 'o excluído concorre', 'Deixou de pagar', 'Não paga'])->assertDontSee(['Falta pagar', 'Atrasada']);
        $this->get("/consorcio/grupos/{$this->group->id}")->assertSee(['Encerrado', '120 dias']);
        $this->get(route('consortium.assembly', [$this->group->id, 6]))->assertSee(['R$ 400,00', 'na proporção do que cada um pagou']);
    }

    private function quotaScreen(ConsortiumQuota $quota): Testable
    {
        return Livewire::test(QuotaShow::class, ['quota' => (string) $quota->id]);
    }
}

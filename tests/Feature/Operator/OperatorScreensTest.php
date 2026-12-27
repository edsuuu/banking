<?php

declare(strict_types=1);

namespace Tests\Feature\Operator;

use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\BlockStatus;
use App\Domain\Blocks\BlockType;
use App\Livewire\Account;
use App\Livewire\Operator;
use App\Models\AccountBlock;
use App\Models\AuditEvent;
use App\Models\ConsortiumBid;
use App\Models\User;
use App\Services\Bank\BusinessDate;
use App\Services\Consortium\BidService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithDatabaseSnapshot;
use Tests\Concerns\WithHolders;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

final class OperatorScreensTest extends TestCase
{
    use RefreshDatabase;
    use WithDatabaseSnapshot;
    use WithHolders;
    use WithOperators;

    private User $marina;

    private User $olga;

    protected function setUp(): void
    {
        parent::setUp();

        $this->marina = $this->holderWithAccount('Marina Costa', 25000);
        $this->olga = $this->operator('Olga Ferraz');
        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_every_operator_address_is_404_to_a_customer_and_opens_to_the_operator(): void
    {
        $visited = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'operador')) {
                continue;
            }

            $url = route((string) $route->getName(), array_fill_keys($route->parameterNames(), $this->walletOf($this->marina)->id));
            // Sem confirmação recente também: a pessoa não pode ser mandada para a tela de senha de um endereço que não existe para ela.
            $this->withSession([])->actingAs($this->marina)->get($url)->assertNotFound();
            $this->withSession(['auth.password_confirmed_at' => time()])->actingAs($this->olga)->get($url)->assertOk();
            $visited++;
        }

        $this->assertSame(8, $visited);
        auth()->logout();
        $this->get('/operador')->assertRedirect(route('login'));
    }

    /**
     * @param  class-string<Component>  $component
     */
    #[DataProvider('components')]
    public function test_the_component_itself_does_not_exist_to_a_customer(string $component): void
    {
        $parameters = $component === Operator\Accounts\Show::class ? ['wallet' => $this->walletOf($this->marina)->id] : [];
        Livewire::actingAs($this->marina)->test($component, $parameters)->assertStatus(404);

        $screen = Livewire::actingAs($this->olga)->test($component, $parameters);
        $everything = $this->snapshot();
        $this->actingAs($this->marina);
        $screen->call('$refresh')->assertStatus(404);
        $this->assertSame($everything, $this->snapshot());
    }

    /**
     * @return array<string, array{class-string<Component>}>
     */
    public static function components(): array
    {
        return [
            'painel' => [Operator\Dashboard::class],
            'contas' => [Operator\Accounts\Index::class],
            'conta' => [Operator\Accounts\Show::class],
            'auditoria' => [Operator\Audit\Index::class],
            'análises' => [Operator\Reviews\Index::class],
            'contestações' => [Operator\Contestations\Index::class],
            'compras contestadas' => [Operator\Contestations\Cards::class],
            'saúde' => [Operator\Health::class],
        ];
    }

    public function test_the_operator_without_an_account_lands_on_the_panel_and_sees_only_the_operation(): void
    {
        $this->actingAs($this->olga)->get('/conta')->assertRedirect(route('operator.dashboard'));
        $this->get('/operador')->assertSee('Operação')->assertSee('Auditoria')->assertDontSee('Transferir')->assertDontSee('Loja');
        $this->actingAs($this->marina)->get('/conta')->assertOk()->assertSee('Transferir')->assertDontSee('Operação');

        $both = $this->holderWithAccount('Rui Alves', 1000);
        $both->forceFill(['role' => 'operator'])->save();
        $this->actingAs($both)->get('/conta')->assertOk()->assertSee('Transferir')->assertSee('Operação');
    }

    public function test_the_panel_counts_what_is_blocked(): void
    {
        $this->screenOf(Operator\Dashboard::class)->assertSee('Nenhuma conta bloqueada')->assertSee('Livro-caixa somando zero');

        $this->block($this->marina, BlockType::Amount, 40000, $this->olga);
        $this->block($this->marina, BlockType::Outbound, operator: $this->olga);

        $screen = $this->screenOf(Operator\Dashboard::class);
        $this->assertSame(
            ['Bloqueios ativos' => '2', 'Contas bloqueadas' => '1', 'Separado por bloqueio' => "R$\u{a0}250,00", 'Falta separar' => "R$\u{a0}150,00"],
            array_map(fn (string $value): string => str_replace('R$ ', "R$\u{a0}", $value), array_column($screen->viewData('counters'), 'value', 'label')),
        );
        $screen->assertSee('Marina Costa');
    }

    public function test_the_search_finds_by_name_number_email_and_document_and_masks_the_document(): void
    {
        $this->holderWithAccount('Bruno Dias', 1000);
        $this->marina->update(['document' => '222.333.444-05']);

        foreach (['marina', (string) $this->walletOf($this->marina)->number, $this->marina->email, '22233344405', '222.333.444-05'] as $search) {
            $this->screenOf(Operator\Accounts\Index::class)->set('search', $search)
                ->assertSee('Marina Costa')->assertDontSee('Bruno Dias')->assertSee('***.333.444-**')->assertDontSeeHtml('222.333.444-05</');
        }

        $this->screenOf(Operator\Accounts\Index::class)->set('search', '%')->assertSee('Nenhuma conta encontrada');
        $this->screenOf(Operator\Accounts\Index::class)->set('onlyBlocked', true)->assertSee('Nenhuma conta encontrada');
        $this->block($this->marina, BlockType::Total, operator: $this->olga);
        $this->screenOf(Operator\Accounts\Index::class)->set('onlyBlocked', true)->assertSee('Marina Costa')->assertDontSee('Bruno Dias');
    }

    public function test_opening_an_account_is_an_event_and_captures_what_is_missing(): void
    {
        $block = $this->block($this->marina, BlockType::Amount, 40000, $this->olga);
        app(WalletService::class)->deposit($this->walletOf($this->marina), 50000, 'entrou');

        $this->accountScreen()->assertSee('Marina Costa')->assertSee(self::NOTE);

        $this->assertSame(0, $block->refresh()->pending_cents);
        $event = AuditEvent::query()->latest('id')->firstOrFail();
        $this->assertSame([AuditAction::AccountViewed->value, $this->olga->id, $this->walletOf($this->marina)->id], [$event->event, $event->actor_id, $event->wallet_id]);
    }

    public function test_the_operator_blocks_an_amount_and_releases_it(): void
    {
        $screen = $this->accountScreen()
            ->set('type', 'amount')->set('reason', 'court_order')->set('amount', '400,00')->set('note', 'Ofício de exemplo número 12')
            ->call('block')->assertHasNoErrors()->assertSee('Conta bloqueada')->assertSet('note', '')
            ->assertSee('ordem judicial');

        $block = AccountBlock::query()->sole();
        $this->assertSame([40000, 15000, 'Ofício de exemplo número 12', $this->olga->id], [$block->amount_cents, $block->pending_cents, $block->internal_note, $block->created_by]);

        $screen->set("releaseNotes.{$block->id}", 'Ofício cumprido')->call('releaseBlock', $block->id)->assertHasNoErrors()->assertSee('Bloqueio encerrado');

        $this->assertSame(BlockStatus::Released, $block->refresh()->status);
        $this->assertSame(25000, app(WalletService::class)->getAvailableBalance($this->walletOf($this->marina)));
    }

    public function test_a_decision_without_a_reason_a_valid_type_or_a_valid_amount_is_refused(): void
    {
        $everything = $this->snapshot(['account_blocks', 'ledger_entries']);

        $this->accountScreen()->call('block')->assertHasErrors('note');
        $this->accountScreen()->set('note', 'curto')->call('block')->assertHasErrors('note');
        $this->accountScreen()->set('note', str_repeat(' ', 20))->call('block')->assertHasErrors('note');
        $this->accountScreen()->set('note', self::NOTE)->set('type', 'inventado')->call('block')->assertHasErrors('type');
        $this->accountScreen()->set('note', self::NOTE)->set('reason', 'inventado')->call('block')->assertHasErrors('reason');
        $this->accountScreen()->set('note', self::NOTE)->set('type', 'amount')->set('amount', '0,00')->call('block')->assertHasErrors('amount');

        $this->assertSame($everything, $this->snapshot(['account_blocks', 'ledger_entries']));

        $block = $this->block($this->marina, BlockType::Outbound, operator: $this->olga);
        $this->accountScreen()->call('releaseBlock', $block->id)->assertHasErrors("releaseNotes.{$block->id}");
        $this->assertSame(BlockStatus::Active, $block->refresh()->status);
    }

    public function test_the_operator_does_not_decide_about_their_own_account(): void
    {
        $rui = $this->holderWithAccount('Rui Alves', 1000);
        $rui->forceFill(['role' => 'operator'])->save();
        $block = $this->block($rui, BlockType::Outbound, operator: $this->olga);

        $screen = Livewire::actingAs($rui)->test(Operator\Accounts\Show::class, ['wallet' => $this->walletOf($rui)->id])->assertSee('Esta conta é sua');
        $screen->set('note', self::NOTE)->call('block')->assertHasErrors('note');
        $screen->set("releaseNotes.{$block->id}", self::NOTE)->call('releaseBlock', $block->id)->assertHasErrors("releaseNotes.{$block->id}");

        $this->assertSame(1, AccountBlock::query()->where('status', BlockStatus::Active)->count());
        $this->assertSame(1, AccountBlock::query()->count());
    }

    public function test_the_block_of_another_account_is_not_released_from_this_one(): void
    {
        $bruno = $this->holderWithAccount('Bruno Dias', 1000);
        $block = $this->block($bruno, BlockType::Total, operator: $this->olga);

        $this->accountScreen()->set("releaseNotes.{$block->id}", self::NOTE)->call('releaseBlock', $block->id)->assertStatus(404);

        $this->assertSame(BlockStatus::Active, $block->refresh()->status);
    }

    #[DataProvider('blockTypes')]
    public function test_the_blocked_person_reads_everything_but_the_internal_note(BlockType $type, ?int $cents, BlockType $effect): void
    {
        $this->travelTo('2026-12-26 10:00');
        $this->block($this->marina, $type, $cents, $this->olga);

        $this->actingAs($this->marina)->get('/conta')->assertOk()
            ->assertSee($type->label())->assertSee('26/12/2026')->assertSee('conferência de segurança')
            ->assertSee($effect->stops())->assertSee($effect->keeps())
            ->assertDontSee(self::NOTE)->assertDontSee('Olga')->assertDontSee($this->olga->email);
    }

    /**
     * @return array<string, array{BlockType, int|null, BlockType}>
     */
    public static function blockTypes(): array
    {
        return [
            'total' => [BlockType::Total, null, BlockType::Total],
            'saída' => [BlockType::Outbound, null, BlockType::Outbound],
            'valor inteiro' => [BlockType::Amount, 10000, BlockType::Amount],
            'valor com parte faltando' => [BlockType::Amount, 40000, BlockType::Total],
        ];
    }

    public function test_with_two_blocks_one_notice_does_not_deny_the_other(): void
    {
        $this->block($this->marina, BlockType::Amount, 10000, $this->olga);
        $this->block($this->marina, BlockType::Outbound, operator: $this->olga);

        Livewire::actingAs($this->marina)->test(Account\Index::class)
            ->assertSee(BlockType::Outbound->stops())->assertDontSee(BlockType::Amount->keeps())
            ->assertSee('Bloqueio de valor')->assertSee('Bloqueio de saída');
    }

    public function test_the_held_balance_is_split_by_reason_and_the_parts_add_up(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $this->walletOf($this->marina);
        Livewire::actingAs($this->marina)->test(Account\Index::class)->assertViewHas('heldParts', []);

        $wallets->deposit($wallet, 500000, 'mais');
        $wallets->createHold($wallet, 1100, 'Outro motivo', 'outro');
        $this->block($this->marina, BlockType::Amount, 40000, $this->olga);
        $this->block($this->marina, BlockType::Amount, 7000, $this->olga);
        $group = app(ConsortiumService::class)->openGroup('Grupo de teste', 120000, 6, 6, app(BusinessDate::class)->today()->addDays(10));
        app(BidService::class)->place(app(ConsortiumService::class)->join($wallet, $group, 6), 1, 'lance');

        $parts = $wallets->getHeldByReason($wallet);
        $this->assertSame(['withdrawals' => 0, 'bids' => ConsortiumBid::query()->sole()->amount_cents, 'blocks' => 47000, 'reviews' => 0, 'others' => 1100], $parts);
        $this->assertSame($wallets->getHeldBalance($wallet), array_sum($parts));
        $this->assertSame(['lances', 'bloqueios', 'outros'], array_keys(Livewire::actingAs($this->marina)->test(Account\Index::class)->viewData('heldParts')));
    }

    public function test_the_audit_screen_filters_and_shows_the_chain(): void
    {
        $this->block($this->marina, BlockType::Outbound, operator: $this->olga);
        $this->accountScreen();
        $screen = $this->screenOf(Operator\Audit\Index::class)->assertSee('A trilha fecha')->assertSee(self::NOTE);
        $this->assertCount(2, $screen->viewData('rows'));

        $this->assertCount(1, $screen->set('event', AuditAction::BlockCreated->value)->viewData('rows'));
        $this->assertCount(1, $screen->set('account', (string) $this->walletOf($this->marina)->number)->viewData('rows'));
        $this->assertCount(1, $screen->set('from', now()->toDateString())->set('to', now()->toDateString())->viewData('rows'));
        $this->assertCount(1, $screen->set('from', 'data inventada')->viewData('rows'));
        $screen->set('from', now()->addDay()->toDateString())->assertSee('Nenhum evento com esses filtros');
        $this->assertCount(0, $screen->set('from', '')->set('account', '999999-9')->viewData('rows'));
    }

    /**
     * @param  class-string<Component>  $component
     */
    private function screenOf(string $component): Testable
    {
        return Livewire::actingAs($this->olga)->test($component);
    }

    private function accountScreen(): Testable
    {
        return Livewire::actingAs($this->olga)->test(Operator\Accounts\Show::class, ['wallet' => $this->walletOf($this->marina)->id]);
    }
}

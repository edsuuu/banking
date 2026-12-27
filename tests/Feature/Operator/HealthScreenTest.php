<?php

declare(strict_types=1);

namespace Tests\Feature\Operator;

use App\Domain\Blocks\BlockType;
use App\Domain\Cards\DisputeReason;
use App\Livewire\Operator\Health;
use App\Models\BankAccount;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Models\WithdrawalMethod;
use App\Services\Bank\BusinessDate;
use App\Services\Cards\CardDisputeService;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\ReadsLogs;
use Tests\Concerns\WithOperators;
use Tests\Feature\Cards\WithCards;
use Tests\TestCase;

/**
 * Dados conhecidos: cada número da tela é comparado com uma consulta direta às tabelas.
 */
final class HealthScreenTest extends TestCase
{
    use ReadsLogs;
    use RefreshDatabase;
    use WithCards;
    use WithOperators;

    private User $marina;

    private User $olga;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount('Marina Costa', 500000);
        $this->olga = $this->operator('Olga Ferraz');
    }

    public function test_an_empty_bank_says_nothing_is_waiting(): void
    {
        $this->advance(7);

        $this->screen()->assertSee('Nunca conferido')->assertSee('Em dia')->assertSee('Nada esperando')->assertSee('Nenhum lançamento nos últimos 7 dias');
    }

    public function test_the_movements_are_what_the_ledger_has(): void
    {
        $this->advance(6);
        app(WalletService::class)->deposit($this->walletOf($this->marina), 1000, 'hoje');
        app(WalletService::class)->deposit($this->walletOf($this->marina), 500, 'hoje-2');

        $screen = $this->screen();
        $today = app(BusinessDate::class)->today()->toDateString();
        $this->assertSame([['label' => 'Depósito', 'today' => 2, 'week' => 3, 'todayCents' => 1500, 'weekCents' => 501500]], $screen->viewData('movements'));
        $this->assertSame(DB::table('ledger_transactions')->where('business_date', $today)->count(), $screen->viewData('movementsToday')['total']);

        $this->advance(1);
        $this->assertSame([['label' => 'Depósito', 'today' => 0, 'week' => 2, 'todayCents' => 0, 'weekCents' => 1500]], $this->screen()->viewData('movements'));
    }

    public function test_refusals_queues_and_held_value_match_the_tables(): void
    {
        $card = $this->cardOf($this->marina);
        $this->authorizePurchase($card, 500001);
        $this->travel(-3)->days();
        $this->authorizePurchase($card, 500001);
        app(CardDisputeService::class)->open($this->buy($card, 1000), DisputeReason::NotReceived, 1000, '', $this->marina);
        $this->travelBack();
        $this->travelTo('2027-01-04 09:00:00');
        $this->withdrawal(5000);
        $this->block($this->marina, BlockType::Amount, 7000, $this->olga);
        app(WalletService::class)->createHold($this->walletOf($this->marina), 300, 'Outro motivo', 'outro');
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => 0, 'created_at' => now()->subHours(2)->getTimestamp()]);
        DB::table('failed_jobs')->insert(['uuid' => 'a', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x']);

        $screen = $this->screen();

        $this->assertSame([['Triagem antifraude', 0, 0], ['Compras no cartão', 1, DB::table('card_purchases')->where('status', 'declined')->count()]], array_map(array_values(...), $screen->viewData('refusals')));
        $this->assertSame(
            ['Operações em conferência' => 0, 'Pix contestados' => 0, 'Compras contestadas' => DB::table('card_disputes')->where('status', 'open')->count(), 'Saques esperando' => DB::table('withdrawal_requests')->where('status', 'pending')->count()],
            array_column($screen->viewData('queues'), 'total', 'label'),
        );
        $this->assertSame('Mais antigo: há 3 dias', array_column($screen->viewData('queues'), 'age', 'label')['Compras contestadas']);
        $this->assertSame(['R$ 50,00', 'R$ 0,00', 'R$ 0,00', 'R$ 70,00', 'R$ 3,00'], $this->plain(array_values($screen->viewData('held'))));
        $this->assertSame(12300, (int) DB::table('ledger_accounts')->where('kind', 'held')->sum('balance_cents'));
        $this->assertSame(['R$ 123,00'], $this->plain([$screen->viewData('heldTotal')]));
        $this->assertSame([1, 1, 'Mais antigo: há 2 horas'], [$screen->viewData('jobs')['waiting'], $screen->viewData('jobs')['failed'], $screen->viewData('jobs')['age']]);
    }

    public function test_the_errors_of_the_day_are_counted_by_channel(): void
    {
        $this->captureLogs();
        Cache::store('file')->forget('log-errors:2027-01-04:cards');
        Cache::store('file')->forget('log-errors:2027-01-04:banking');

        Log::channel('cards')->error('[ERRO] teste');
        Log::channel('cards')->critical('[ERRO] teste');
        Log::channel('cards')->warning('[WARN] teste');
        Log::channel('banking')->error('[ERRO] teste');

        $errors = $this->screen()->viewData('channels');
        $this->assertSame([1, 2], [$errors['Dinheiro'], $errors['Cartão']]);

        $this->travel(1)->days();
        $this->assertSame(0, $this->screen()->viewData('errorsTotal'));
    }

    public function test_a_late_routine_says_how_many_days(): void
    {
        app(BusinessDate::class)->advance(1);
        $this->screen()->assertSee('Atrasada 1 dia')->assertSee('04/01/2027');

        app(BusinessDate::class)->advance(2);
        $this->screen()->assertSee('Atrasada 3 dias');
    }

    public function test_checking_now_shows_the_result_of_the_audit(): void
    {
        $this->screen()->call('check')->assertHasNoErrors()->assertSee('Tudo fecha')->assertSee('04/01/2027 às 09:00');

        LedgerAccount::query()->where('code', 'settlement')->update(['balance_cents' => -1]);

        $this->screen()->assertSee('Tudo fecha')->call('check')->assertDontSee('Tudo fecha')->assertSee('Não fecha')->assertSee('a soma de todos os saldos deveria ser zero');
    }

    private function screen(): Testable
    {
        return Livewire::actingAs($this->olga)->test(Health::class);
    }

    private function withdrawal(int $cents): void
    {
        app(WalletService::class)->requestWithdrawal(
            $this->walletOf($this->marina), $cents, (int) WithdrawalMethod::query()->where('code', 'pix')->value('id'),
            BankAccount::query()->create(['business_id' => $this->marina->business_id, 'bank_code' => '001', 'bank_name' => 'Banco do Brasil', 'agency' => '1234', 'account' => '56789-0', 'holder_name' => 'Marina Costa', 'holder_document' => '52998224725', 'is_active' => true]),
            'saque', $this->confirmation(),
        );
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function plain(array $values): array
    {
        return array_map(fn (string $value): string => str_replace("\u{a0}", ' ', $value), $values);
    }
}

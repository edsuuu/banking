<?php

declare(strict_types=1);

namespace Tests\Feature\Simulator;

use App\Domain\Money;
use App\Livewire\Simulator\Index;
use App\Models\User;
use App\Services\Bank\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class SimulatorTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    private User $marina;

    protected function setUp(): void
    {
        parent::setUp();

        config(['banking.simulator' => true]);
        $this->marina = $this->holderWithAccount();
    }

    public function test_the_deposit_credits_the_account(): void
    {
        Livewire::actingAs($this->marina)->test(Index::class)
            ->set('amount', '1.234,56')
            ->call('deposit')
            ->assertHasNoErrors()
            ->assertSet('amount', '')
            ->assertDispatched('balance-changed');

        $this->assertSame(123456, $this->cents($this->marina));
    }

    public function test_two_deposits_of_the_same_value_are_two_deposits(): void
    {
        Livewire::actingAs($this->marina)->test(Index::class)
            ->set('amount', '10,00')->call('deposit')
            ->set('amount', '10,00')->call('deposit');

        $this->assertSame(2000, $this->cents($this->marina));
    }

    public function test_a_deposit_above_the_highest_balance_is_refused_and_the_account_keeps_working(): void
    {
        Livewire::actingAs($this->marina)->test(Index::class)
            ->set('amount', '9.999.999.999.999,99')->call('deposit')->assertHasNoErrors()
            ->set('amount', '0,01')->call('deposit')->assertHasErrors('amount')->assertSee('saldo máximo');

        $this->assertSame(Money::MAX_CENTS, $this->cents($this->marina));
        $this->get('/conta')->assertOk();
    }

    public function test_with_the_simulator_off_the_direct_action_gets_404_and_credits_nothing(): void
    {
        $screen = Livewire::actingAs($this->marina)->test(Index::class)->set('amount', '10,00')->set('days', '5');
        $today = app(BusinessDate::class)->today();

        config(['banking.simulator' => false]);

        $screen->call('deposit')->assertStatus(404);
        $this->assertSame(0, $this->cents($this->marina));
        $this->assertDatabaseCount('ledger_transactions', 0);

        config(['banking.simulator' => true]);
        $screen = Livewire::actingAs($this->marina)->test(Index::class)->set('days', '5');
        config(['banking.simulator' => false]);

        $screen->call('advanceDays')->assertStatus(404);
        $this->assertTrue($today->equalTo(app(BusinessDate::class)->today()));
    }

    public function test_the_card_only_shows_up_with_the_simulator_on(): void
    {
        $this->actingAs($this->marina)->get('/conta')->assertSee('Simulador');

        config(['banking.simulator' => false]);
        $this->get('/conta')->assertDontSee('Simulador');
    }

    public function test_the_simulator_is_off_by_default(): void
    {
        putenv('BANKING_SIMULATOR');
        unset($_ENV['BANKING_SIMULATOR'], $_SERVER['BANKING_SIMULATOR']);

        $this->assertFalse((require base_path('config/banking.php'))['simulator']);
    }

    public function test_wrong_amounts_and_days_are_refused(): void
    {
        $today = app(BusinessDate::class)->today();
        $screen = Livewire::actingAs($this->marina)->test(Index::class);

        foreach (['', '0,00', '-5,00', 'dez', '1e3'] as $amount) {
            $screen->set('amount', $amount)->call('deposit')->assertHasErrors('amount');
        }

        foreach (['', '0', '-1', '61', '1.5', 'dois'] as $days) {
            $screen->set('days', $days)->call('advanceDays')->assertHasErrors('days');
        }

        $this->assertSame(0, $this->cents($this->marina));
        $this->assertTrue($today->equalTo(app(BusinessDate::class)->today()));
    }

    public function test_advancing_days_moves_the_date_and_runs_the_routine(): void
    {
        $today = app(BusinessDate::class)->today();

        Livewire::actingAs($this->marina)->test(Index::class)->set('days', '30')->call('advanceDays')->assertHasNoErrors();

        $this->assertSame($today->addDays(30)->toDateString(), app(BusinessDate::class)->today()->toDateString());
        $this->assertDatabaseHas('bank_settings', ['last_run_date' => $today->addDays(30)->toDateString()]);
    }
}

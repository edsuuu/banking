<?php

declare(strict_types=1);

namespace Tests\Feature\Withdrawals;

use App\Livewire\Withdrawals\Form;
use App\Livewire\Withdrawals\Index;
use App\Models\BankAccount;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class WithdrawalScreenTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    private User $marina;

    protected function setUp(): void
    {
        parent::setUp();

        config(['banking.simulator' => true]);
        $this->marina = $this->holderWithAccount('Marina Costa', 50000);
        $this->bankAccount($this->marina);
        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_the_request_holds_the_money_and_keeps_where_it_goes(): void
    {
        $this->form('200,00')->call('submit')->assertHasNoErrors()->assertDispatched('withdrawal-created')->assertDispatched('closeModal');

        $this->assertSame([30000, 20000], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
        $this->assertSame('Banco do Brasil - Ag: 1234 | CC: 56789-0', WithdrawalRequest::query()->sole()->formatted_bank_account);
    }

    public function test_an_expired_confirmation_holds_nothing_and_asks_again(): void
    {
        $screen = $this->form('200,00');

        $this->travel(16)->minutes();

        $screen->call('submit')->assertRedirect(route('password.confirm'))->assertNotDispatched('withdrawal-created');
        $this->assertSame([50000, 0], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
        $this->assertDatabaseCount('withdrawal_requests', 0);
    }

    public function test_the_new_withdrawal_button_asks_for_the_confirmation_before_the_form(): void
    {
        Livewire::actingAs($this->marina)->test(Index::class)
            ->call('openForm')->assertDispatched('openModal', 'withdrawals.form')
            ->call('openBankAccountForm')->assertDispatched('openModal', 'withdrawals.account-form')
            ->assertNoRedirect();

        session()->forget('auth.password_confirmed_at');
        Livewire::test(Index::class)->call('openForm')->assertRedirect(route('password.confirm'))->assertNotDispatched('openModal');
    }

    #[DataProvider('wrongAmounts')]
    public function test_a_wrong_amount_is_refused_with_a_message(string $amount): void
    {
        $this->form($amount)->call('submit')->assertHasErrors('amount');

        $this->assertSame([50000, 0], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function wrongAmounts(): array
    {
        return ['em branco' => [''], 'zero' => ['0,00'], 'abaixo do mínimo' => ['49,99'], 'negativo' => ['-100,00'], 'acima do saldo' => ['500,01']];
    }

    public function test_without_a_bank_account_nothing_is_held(): void
    {
        BankAccount::query()->delete();

        $this->form('200,00')->call('submit')->assertHasErrors('amount');

        $this->assertSame(0, $this->cents($this->marina, 'held'));
    }

    public function test_who_has_no_open_account_gets_404(): void
    {
        $screen = $this->form('200,00');

        $this->actingAs($this->holder('Sem Conta'));
        $screen->call('submit')->assertStatus(404);

        $this->assertDatabaseCount('withdrawal_requests', 0);
    }

    public function test_the_holder_cancels_and_the_money_returns(): void
    {
        $withdrawal = $this->requested();

        Livewire::test(Index::class)->call('cancel', $withdrawal->id)->assertHasNoErrors();

        $this->assertSame('cancelled', $withdrawal->refresh()->status);
        $this->assertSame([50000, 0], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
    }

    public function test_the_simulator_settles_or_rejects(): void
    {
        $settled = $this->requested();
        Livewire::test(Index::class)->call('settle', $settled->id)->assertHasNoErrors();
        $rejected = $this->requested();
        Livewire::test(Index::class)->call('reject', $rejected->id)->assertHasNoErrors();

        $this->assertSame(['completed', 'failed'], [$settled->refresh()->status, $rejected->refresh()->status]);
        $this->assertSame([30000, 0], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
    }

    public function test_with_the_simulator_off_settling_and_rejecting_get_404(): void
    {
        $withdrawal = $this->requested();

        foreach (['settle', 'reject'] as $action) {
            config(['banking.simulator' => true]);
            $screen = Livewire::test(Index::class)->assertSee('Simulador');
            config(['banking.simulator' => false]);
            $screen->call($action, $withdrawal->id)->assertStatus(404);
        }

        Livewire::test(Index::class)->assertDontSee('Simulador');
        $this->assertSame('pending', $withdrawal->refresh()->status);
        $this->assertSame(20000, $this->cents($this->marina, 'held'));
    }

    public function test_a_finished_withdrawal_shows_a_message_instead_of_moving_money(): void
    {
        $withdrawal = $this->requested();
        $screen = Livewire::test(Index::class);
        Livewire::test(Index::class)->call('settle', $withdrawal->id);

        $screen->call('cancel', $withdrawal->id)->assertHasErrors('withdrawal');

        $this->assertSame('completed', $withdrawal->refresh()->status);
        $this->assertSame([30000, 0], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
    }

    #[DataProvider('actions')]
    public function test_a_withdrawal_of_someone_else_does_not_exist(string $action): void
    {
        $withdrawal = $this->requested();

        $this->actingAs($this->holderWithAccount('Bruno Dias', 50000));

        try {
            Livewire::test(Index::class)->assertDontSee('200,00')->call($action, $withdrawal->id)->assertStatus(404);
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame('pending', $withdrawal->refresh()->status);
        $this->assertSame(20000, $this->cents($this->marina, 'held'));
    }

    /**
     * @return list<array{string}>
     */
    public static function actions(): array
    {
        return [['cancel'], ['settle'], ['reject']];
    }

    private function requested(): WithdrawalRequest
    {
        $this->form('200,00')->call('submit')->assertHasNoErrors();

        return WithdrawalRequest::query()->latest('id')->firstOrFail();
    }

    private function form(string $amount): Testable
    {
        return Livewire::actingAs($this->marina)->test(Form::class)->set('amount', $amount);
    }

    private function bankAccount(User $user): void
    {
        BankAccount::query()->create([
            'business_id' => $user->business_id,
            'bank_code' => '001',
            'bank_name' => 'Banco do Brasil',
            'agency' => '1234',
            'account' => '56789-0',
            'holder_name' => $user->name,
            'holder_document' => '52998224725',
            'is_active' => true,
        ]);
    }
}

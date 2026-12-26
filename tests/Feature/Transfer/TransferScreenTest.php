<?php

declare(strict_types=1);

namespace Tests\Feature\Transfer;

use App\Domain\Money;
use App\Livewire\Transfer\Index;
use App\Models\User;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class TransferScreenTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    private User $marina;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->marina = $this->holderWithAccount('Marina Costa', 50000);
        $this->bruno = $this->holderWithAccount('Bruno Dias');
        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_the_name_appears_before_the_money_moves(): void
    {
        $screen = $this->review('150,00')->assertHasNoErrors()->assertSee(['Bruno Dias', 'R$ 150,00']);

        $this->assertSame(50000, $this->cents($this->marina));

        $screen->call('confirm')->assertHasNoErrors()->assertSee('Transferência feita');

        $this->assertSame([35000, 15000], [$this->cents($this->marina), $this->cents($this->bruno)]);
    }

    public function test_confirming_twice_moves_money_once(): void
    {
        $this->review('150,00')->call('confirm')->call('confirm');

        $this->assertSame([35000, 15000], [$this->cents($this->marina), $this->cents($this->bruno)]);
    }

    public function test_an_expired_confirmation_moves_nothing_and_asks_again(): void
    {
        $screen = $this->review('150,00');

        $this->travel(16)->minutes();

        $screen->call('confirm')->assertRedirect(route('password.confirm'));
        $this->assertSame([50000, 0], [$this->cents($this->marina), $this->cents($this->bruno)]);
    }

    public function test_who_never_confirmed_moves_nothing(): void
    {
        $screen = $this->review('150,00');
        session()->forget('auth.password_confirmed_at');

        $screen->call('confirm')->assertRedirect(route('password.confirm'));
        $this->assertSame(50000, $this->cents($this->marina));
    }

    public function test_the_page_itself_asks_for_a_confirmation_of_fifteen_minutes(): void
    {
        $this->actingAs($this->marina)->withSession(['auth.password_confirmed_at' => time() - 901])
            ->get('/transferir')->assertRedirect('/user/confirm-password');
    }

    public function test_confirming_without_reviewing_moves_nothing(): void
    {
        Livewire::actingAs($this->marina)->test(Index::class)
            ->set('number', $this->walletOf($this->bruno)->number)
            ->set('amount', '150,00')
            ->call('confirm');

        $this->assertSame(50000, $this->cents($this->marina));
    }

    /**
     * @param  array<string, string>  $fields
     */
    #[DataProvider('wrongFields')]
    public function test_a_wrong_field_is_refused_with_a_message(array $fields, string $error): void
    {
        $screen = Livewire::actingAs($this->marina)->test(Index::class)
            ->set('number', $this->walletOf($this->bruno)->number)
            ->set('amount', '10,00');

        foreach ($fields as $field => $value) {
            $screen->set($field, $value);
        }

        $screen->call('review')->assertHasErrors($error)->assertSet('step', 'form')->call('confirm');

        $this->assertSame(50000, $this->cents($this->marina));
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function wrongFields(): array
    {
        return [
            'conta que não existe' => [['number' => '999999-0'], 'number'],
            'dígito errado' => [['number' => '000002-8'], 'number'],
            'conta em branco' => [['number' => ''], 'number'],
            'outra agência' => [['branch' => '9999'], 'number'],
            'valor zero' => [['amount' => '0,00'], 'amount'],
            'valor negativo' => [['amount' => '-10,00'], 'amount'],
            'valor em branco' => [['amount' => ''], 'amount'],
            'valor com ponto decimal' => [['amount' => '10.00'], 'amount'],
            'valor acima do saldo' => [['amount' => '500,01'], 'amount'],
            'valor absurdo' => [['amount' => str_repeat('9', 30)], 'amount'],
        ];
    }

    public function test_the_own_account_is_refused(): void
    {
        Livewire::actingAs($this->marina)->test(Index::class)
            ->set('number', $this->walletOf($this->marina)->number)
            ->set('amount', '10,00')
            ->call('review')
            ->assertHasErrors('number')
            ->assertSee('própria conta');
    }

    public function test_an_account_that_was_never_opened_does_not_exist_for_others(): void
    {
        $unopened = $this->holder('Sem Conta');
        $unopened->business?->wallet()->create();

        Livewire::actingAs($this->marina)->test(Index::class)
            ->set('number', '000003-5')
            ->set('amount', '10,00')
            ->call('review')
            ->assertHasErrors('number')
            ->assertDontSee('Sem Conta');
    }

    public function test_a_balance_spent_meanwhile_refuses_and_moves_nothing(): void
    {
        $first = $this->review('400,00');
        $second = $this->review('400,00');

        $first->call('confirm')->assertHasNoErrors();
        $second->call('confirm')->assertHasErrors('amount')->assertSee('Saldo insuficiente');

        $this->assertSame([10000, 40000], [$this->cents($this->marina), $this->cents($this->bruno)]);
    }

    public function test_nobody_breaks_the_account_of_another_with_more_than_the_highest_balance(): void
    {
        app(WalletService::class)->deposit($this->walletOf($this->marina), Money::MAX_CENTS - 50000, 'cheia');
        app(WalletService::class)->deposit($this->walletOf($this->bruno), 100, 'um-real');

        $this->review('9.999.999.999.999,99')->call('confirm')->assertHasErrors('amount')->assertSee('saldo máximo');

        $this->assertSame([Money::MAX_CENTS, 100], [$this->cents($this->marina), $this->cents($this->bruno)]);

        foreach ([$this->marina, $this->bruno] as $user) {
            foreach (['/conta', '/extrato', '/transferir', '/withdrawals'] as $page) {
                $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get($page)->assertOk();
            }
        }
    }

    public function test_the_browser_changes_neither_destination_nor_amount_nor_key_after_the_review(): void
    {
        foreach (['destinationId' => 1, 'reviewedCents' => 1, 'operationKey' => 'outra', 'step' => 'review'] as $property => $value) {
            try {
                $this->review('10,00')->set($property, $value);
                $this->fail("A propriedade {$property} aceitou o valor do navegador.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[DataProvider('innerMethods')]
    public function test_the_browser_cannot_call_the_inner_methods(string $method): void
    {
        $this->expectException(MethodNotFoundException::class);

        $this->review('10,00')->call($method);
    }

    /**
     * @return list<array{string}>
     */
    public static function innerMethods(): array
    {
        return [['account'], ['confirmation'], ['moveMoney'], ['renewKey']];
    }

    // O estado da tela de uma pessoa reaproveitado na sessão de outra: vale a conta de quem está na sessão.
    public function test_the_money_leaves_the_account_of_who_is_logged_in(): void
    {
        $screen = $this->review('10,00');
        $ana = $this->holderWithAccount('Ana Prado', 5000);

        $this->actingAs($ana);
        $screen->call('confirm');

        $this->assertSame([50000, 4000, 1000], [$this->cents($this->marina), $this->cents($ana), $this->cents($this->bruno)]);
    }

    public function test_who_has_no_open_account_gets_404_and_moves_nothing(): void
    {
        $screen = $this->review('10,00');

        $this->actingAs($this->holder('Sem Conta'));
        $screen->call('confirm')->assertStatus(404);

        $this->assertSame([50000, 0], [$this->cents($this->marina), $this->cents($this->bruno)]);
    }

    public function test_searching_accounts_by_number_has_a_limit(): void
    {
        config(['banking.security.money_actions_per_minute' => 3]);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->review('10,00')->assertHasNoErrors();
        }

        $this->review('10,00')->assertHasErrors('number')->assertDontSee('Bruno Dias');
    }

    private function review(string $amount): Testable
    {
        return Livewire::actingAs($this->marina)->test(Index::class)
            ->set('number', $this->walletOf($this->bruno)->number)
            ->set('amount', $amount)
            ->call('review');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Loans;

use App\Domain\Loans\InstallmentStatus;
use App\Livewire\Loans\Contract;
use App\Livewire\Loans\Index;
use App\Livewire\Loans\Show;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LoanScreensTest extends TestCase
{
    use RefreshDatabase;
    use WithLoans;

    private const string CONTRACT_URL = '/emprestimos/contratar?sistema=price&valor=1000000&parcelas=12';

    private User $marina;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2026-12-23');
        $this->marina = $this->holderWithAccount();
        $this->actingAs($this->marina)->session(['auth.password_confirmed_at' => now()->getTimestamp()]);
    }

    public function test_the_simulation_puts_price_and_sac_side_by_side(): void
    {
        Livewire::test(Index::class)
            ->assertSee(['Empréstimos', 'R$ 20.000,00'])
            ->set('amount', '10.000,00')->set('installments', '12')->call('simulate')
            ->assertHasNoErrors()
            ->assertSee(['Tabela Price', '46,91%', 'R$ 9.791,57', 'R$ 11.983,61', 'SAC', '46,95%', 'R$ 9.800,05', 'R$ 11.885,00'])
            ->assertSee(['23/01/2027', '708,63', '290,00', '998,63', '9.291,37'])
            ->set('system', 'sac')
            ->assertSee(['833,33', '1.123,33', '9.166,67']);
    }

    #[DataProvider('refusedSimulations')]
    public function test_a_simulation_out_of_range_explains_the_field(string $amount, string $installments, string $field, string $message): void
    {
        Livewire::test(Index::class)
            ->set('amount', $amount)->set('installments', $installments)->call('simulate')
            ->assertHasErrors($field)->assertSee($message);
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function refusedSimulations(): array
    {
        return [
            'sem valor' => ['', '12', 'amount', 'Informe o valor'],
            'abaixo do mínimo' => ['499,99', '12', 'amount', 'R$ 500,00'],
            'acima do limite' => ['20.000,01', '12', 'amount', 'R$ 20.000,00'],
            'parcelas em branco' => ['1.000,00', '', 'installments', 'de 2 a 24'],
            'parcelas com letra' => ['1.000,00', 'doze', 'installments', 'de 2 a 24'],
            'parcelas demais' => ['1.000,00', '25', 'installments', 'de 2 a 24'],
        ];
    }

    public function test_a_company_simulates_but_has_no_way_to_contract(): void
    {
        $this->marina->update(['document' => '11.222.333/0001-81']);

        Livewire::test(Index::class)
            ->set('amount', '10.000,00')->call('simulate')
            ->assertSee(['46,91%', 'pessoa física'])
            ->assertDontSee('/emprestimos/contratar', false);

        $this->contract()->call('confirm')->assertHasErrors('contract');
        $this->assertSame(0, Loan::query()->count());
    }

    public function test_the_contract_page_asks_for_a_recent_confirmation(): void
    {
        $this->get(self::CONTRACT_URL)->assertOk();
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp() - 901])->get(self::CONTRACT_URL)->assertRedirect('/user/confirm-password');
    }

    public function test_the_contract_shows_every_cost_before_the_button(): void
    {
        $this->contract()->assertSee([
            'R$ 9.791,57', 'R$ 170,43', 'R$ 38,00', '2,90% ao mês', '40,92% ao ano', '46,91% ao ano', 'R$ 11.983,61',
            '2,00%', '1,00% ao mês', 'só multa e mora', 'quitar antes', 'IOF complementar', 'Contratar empréstimo',
        ]);
    }

    public function test_contracting_releases_once_and_opens_the_contract(): void
    {
        $screen = $this->contract();
        $screen->call('confirm')->assertHasNoErrors()->assertRedirect(route('loans.show', Loan::query()->sole()));
        $screen->call('confirm');

        $this->assertSame([1, 979157], [Loan::query()->count(), $this->cents($this->marina)]);
    }

    public function test_an_expired_confirmation_releases_nothing(): void
    {
        $screen = $this->contract();
        $this->travel(16)->minutes();

        $screen->call('confirm')->assertRedirect(route('password.confirm'));
        $this->assertSame([0, 0], [Loan::query()->count(), $this->cents($this->marina)]);
    }

    public function test_the_day_turning_during_the_review_asks_for_another_look(): void
    {
        $screen = $this->contract();
        $this->advance(1);

        $screen->call('confirm')->assertHasErrors('contract')->assertSee('24/01/2027');
        $this->assertSame(0, Loan::query()->count());

        $screen->call('confirm')->assertHasNoErrors();
        $this->assertSame(1, Loan::query()->count());
    }

    #[DataProvider('lockedFields')]
    public function test_the_browser_does_not_change_what_was_reviewed(string $field, mixed $value): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->contract()->set($field, $value);
    }

    /**
     * @return list<array{string, mixed}>
     */
    public static function lockedFields(): array
    {
        return [['principalCents', 1], ['installments', 2], ['system', 'sac'], ['quotedOn', '2020-01-01'], ['operationKey', 'outra']];
    }

    #[DataProvider('brokenAddresses')]
    public function test_a_broken_address_goes_back_to_the_simulation(string $query): void
    {
        $this->get("/emprestimos/contratar{$query}")->assertRedirect(route('loans.index'));
    }

    /**
     * @return list<array{string}>
     */
    public static function brokenAddresses(): array
    {
        return [
            [''],
            ['?sistema=outro&valor=1000000&parcelas=12'],
            ['?sistema=price&valor=abc&parcelas=12'],
            ['?sistema=price&valor=1000000&parcelas=99'],
            ['?sistema=price&valor=99999999999999999999999&parcelas=12'],
            ['?sistema[]=price&valor[]=1&parcelas[]=12'],
        ];
    }

    public function test_paying_an_overdue_installment_shows_the_charges_and_happens_once(): void
    {
        $loan = $this->borrow($this->marina);
        $this->emptyAccount($this->marina);
        $this->advance(34);

        $screen = Livewire::test(Show::class, ['loan' => (string) $loan->id])
            ->assertSee(['Atrasada', 'R$ 19,97', 'R$ 1,00', 'R$ 1.019,60', 'IOF complementar'])
            ->call('pay', 1)->assertHasErrors('payment.1')->assertSee('Saldo insuficiente');

        $this->deposit($this->marina, 200000);
        $screen->call('pay', 1)->assertHasNoErrors()->assertSee('Parcela 1 paga');
        $screen->call('pay', 1);

        $this->assertSame(200000 - 101960, $this->cents($this->marina));
        $this->assertSame(InstallmentStatus::Paid, $this->installment($loan, 1)->status);
    }

    public function test_a_future_installment_has_no_button_and_is_refused(): void
    {
        $loan = $this->borrow($this->marina);

        Livewire::test(Show::class, ['loan' => (string) $loan->id])
            ->assertDontSee('Pagar parcela')
            ->call('pay', 1)->assertHasErrors('payment.1')
            ->call('pay', 99)->assertNotFound();

        $this->assertSame(979157, $this->cents($this->marina));
    }

    public function test_the_contract_of_someone_else_does_not_exist(): void
    {
        $loan = $this->borrow($this->holderWithAccount('Bruno Dias'));

        $this->get("/emprestimos/{$loan->id}")->assertNotFound();
        $this->get('/emprestimos/999999')->assertNotFound();
        $this->get('/emprestimos/99999999999999999999999')->assertNotFound();
        $this->get('/emprestimos')->assertOk()->assertDontSee($loan->identifier());
    }

    public function test_the_list_and_the_settled_contract(): void
    {
        $this->deposit($this->marina, 500000);
        $loan = $this->borrow($this->marina, 100000, 2);

        $this->get('/emprestimos')->assertSee([$loan->identifier(), 'R$ 1.000,00', '0 de 2']);
        $this->advance(70);
        $this->get('/emprestimos')->assertSee('Quitado');
        $this->get("/emprestimos/{$loan->id}")->assertSee(['Quitado', '23/02/2027']);
    }

    private function contract(): Testable
    {
        return Livewire::withQueryParams(['sistema' => 'price', 'valor' => '1000000', 'parcelas' => '12'])->test(Contract::class);
    }
}

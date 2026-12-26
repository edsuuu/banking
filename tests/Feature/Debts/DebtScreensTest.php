<?php

declare(strict_types=1);

namespace Tests\Feature\Debts;

use App\Domain\Debts\AgreementStatus;
use App\Livewire\Debts\Index;
use App\Livewire\Debts\Propose;
use App\Livewire\Debts\Show;
use App\Livewire\Loans\Show as LoanShow;
use App\Models\DebtAgreement;
use App\Models\LedgerTransaction;
use App\Models\Loan;
use App\Models\User;
use App\Services\Loans\LoanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DebtScreensTest extends TestCase
{
    use RefreshDatabase;
    use WithAgreements;

    private User $marina;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2027-04-01');
        $this->marina = $this->holderWithAccount();
        $this->loan = $this->loanOfTheExample($this->marina);
        $this->actingAs($this->marina);
    }

    public function test_the_list_shows_fine_late_interest_and_the_total_until_today(): void
    {
        $this->advance(10);

        Livewire::test(Index::class)
            ->assertSee(['Total em atraso hoje', 'R$ 1.103,33', '1.000,00', '100,00', '3,33', 'há 10 dias', 'renegociação com todos os credores']);
    }

    public function test_without_arrears_the_list_says_so(): void
    {
        $this->actingAs($this->holderWithAccount('Bruno Dias'));

        Livewire::test(Index::class)->assertSee('Nenhuma parcela em atraso')->assertDontSee('Acordos e propostas');
    }

    public function test_the_proposal_puts_cash_and_installments_side_by_side(): void
    {
        $this->propose()
            ->assertSee(['R$ 1.100,00', 'R$ 80,00', 'R$ 1.020,00'])
            ->set('downPayment', '150,00')->set('installments', '6')->call('calculate')
            ->assertHasNoErrors()
            ->assertSee(['R$ 50,00', 'R$ 150,00', '01/05/2027', 'R$ 159,00', '01/10/2027', 'R$ 151,50', '1,00%', 'R$ 31,50', 'R$ 1.081,50', '12,66%']);

        $this->assertSame(0, DebtAgreement::query()->count());
    }

    #[DataProvider('refusedTerms')]
    public function test_terms_out_of_range_explain_the_field(string $downPayment, string $installments, string $field, string $message): void
    {
        $this->propose()
            ->set('downPayment', $downPayment)->set('installments', $installments)->call('calculate')
            ->assertHasErrors($field)->assertSee($message)->assertDontSee('Ver termos do parcelado');
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function refusedTerms(): array
    {
        return [
            'sem entrada' => ['', '6', 'downPayment', 'Informe o valor'],
            'entrada baixa' => ['104,99', '6', 'downPayment', 'A entrada vai de R$ 105,00'],
            'entrada maior que a dívida' => ['2.000,00', '6', 'downPayment', 'R$ 1.049,94'],
            'parcelas demais' => ['150,00', '13', 'installments', 'de 2 a 12'],
            'parcelas com letra' => ['150,00', 'seis', 'installments', 'de 2 a 12'],
        ];
    }

    public function test_the_terms_come_before_the_acceptance(): void
    {
        $this->propose()->set('downPayment', '150,00')->call('calculate')->call('proposeInstallments')
            ->assertRedirect(route('debts.show', DebtAgreement::query()->sole()->id));

        $this->show(DebtAgreement::query()->sole())
            ->assertSee(['válida até', '03/04/2027', 'Sai do seu saldo agora', 'R$ 150,00', 'Você confirma a dívida. Este acordo não substitui o contrato original'])
            ->assertSee(['5 dias depois do vencimento', '07/05/2027', 'O desconto de', 'juros do acordo inclusive', 'quitar antes com desconto dos juros', 'IOF complementar', 'banco fictício'])
            ->assertDontSee(['última chance', 'dívida quitada', 'nova dívida']);
    }

    public function test_accepting_shows_the_agreement_with_the_terms_and_the_receipt(): void
    {
        $this->deposit($this->marina, 15000);
        $agreement = $this->proposeInInstallments($this->loan);

        $this->show($agreement)->call('accept')->assertHasNoErrors()
            ->assertSee(['Acordo aceito. R$ 150,00 saíram do seu saldo.', 'Ver comprovante', 'Termos aceitos', 'aceito em', 'Saldo devedor do acordo', 'R$ 900,00', '0 de 6'])
            ->assertDontSee('Voltar sem aceitar');

        $this->get(route('receipt.show', $this->posted("agreement:{$agreement->id}:down-payment")->id))->assertOk()->assertSee('Entrada de acordo');
        Livewire::test(Index::class)->assertSee([$agreement->identifier(), 'próxima em 01/05/2027', 'Nenhuma parcela em atraso']);
        Livewire::test(LoanShow::class, ['loan' => $this->loan->id])->assertSee([$agreement->identifier(), 'Em acordo'])->assertDontSee('Pagar parcela');
    }

    public function test_the_acceptance_shows_the_day_of_the_bank_and_not_of_the_clock(): void
    {
        $this->advance(10);
        $this->deposit($this->marina, 15000);

        $this->show($this->proposeInInstallments($this->loan))->call('accept')->assertHasNoErrors()->assertSee('11/04/2027 às 09:00');
    }

    public function test_without_balance_the_screen_explains_and_nothing_is_accepted(): void
    {
        $agreement = $this->proposeInInstallments($this->loan);

        $this->show($agreement)->call('accept')->assertHasErrors('accept')->assertSee(['Saldo insuficiente. Disponível: R$ 0,00.', 'Aceitar acordo']);

        $this->assertSame(AgreementStatus::Proposed, $agreement->refresh()->status);
    }

    public function test_the_installment_is_paid_by_the_button_inside_the_tolerance(): void
    {
        $this->deposit($this->marina, 15000);
        $agreement = $this->accept($this->proposeInInstallments($this->loan));
        $this->show($agreement)->assertDontSee('Pagar parcela 1')->call('pay', 1)->assertHasErrors('payment');

        $this->advance(31);
        $this->deposit($this->marina, 15900);
        Livewire::test(Index::class)->assertSee('Parcela vencida');
        $this->show($agreement)->assertSee(['Pagar parcela 1', 'Sem acréscimo até', '06/05/2027'])
            ->call('pay', 1)->assertHasNoErrors()->assertSee(['Parcela 1 do acordo paga.', '1 de 6'])->assertDontSee('Pagar parcela 1');

        $this->assertSame(0, $this->cents($this->marina));
    }

    public function test_the_broken_agreement_shows_date_reason_and_where_the_money_went(): void
    {
        $this->deposit($this->marina, 15000);
        $agreement = $this->accept($this->proposeInInstallments($this->loan));
        $this->advance(36);

        $this->show($agreement)->assertSee(['Quebrado em', '07/05/2027', 'A parcela 1, de 01/05/2027, não foi paga até 06/05/2027.', 'R$ 150,00', '100,00', '50,00', '961,40', 'Sem efeito']);
        Livewire::test(Index::class)->assertSee(['já pago', 'R$ 150,00', '961,40', 'Quebrado']);
        Livewire::test(LoanShow::class, ['loan' => $this->loan->id])->assertSee(['Já pago', '− R$ 150,00', 'R$ 961,40', 'Ver acordo para o que está em atraso']);
    }

    public function test_the_fulfilled_agreement_keeps_the_discount_on_screen(): void
    {
        $this->deposit($this->marina, 102000);
        $agreement = $this->proposeCash($this->loan);

        $this->show($agreement)->assertSee('nem como o acordo quebrar')->call('accept')->assertHasNoErrors()->assertSee(['Cumprido em', 'R$ 80,00']);
    }

    public function test_a_proposal_that_expired_or_fell_explains_why(): void
    {
        $this->deposit($this->marina, 200000);
        [$expired, $fallen] = [$this->proposeInInstallments($this->loan), $this->proposeCash($this->loan)];
        app(LoanService::class)->pay($this->installment($this->loan, 1));

        $this->show($fallen)->assertSee('uma das parcelas dela foi paga ou entrou em outro acordo')->assertDontSee('Voltar sem aceitar');
        $this->advance(3);
        $this->show($expired)->assertSee('Esta proposta valeu até 03/04/2027.')->call('accept')->assertHasErrors('accept');
        Livewire::test(Index::class)->assertDontSee('Acordos e propostas');
    }

    public function test_the_proposal_screen_of_a_loan_without_arrears_goes_back_to_the_list(): void
    {
        $this->deposit($this->marina, 200000);
        $screen = $this->propose();
        app(LoanService::class)->pay($this->installment($this->loan, 1));

        $screen->call('proposeCash')->assertHasErrors('cash')->assertSee('Nada em atraso neste contrato');
        $this->propose()->assertRedirect(route('debts.index'));
    }

    public function test_the_debt_and_the_agreement_of_someone_else_do_not_exist(): void
    {
        $this->deposit($this->marina, 15000);
        $agreement = $this->proposeInInstallments($this->loan);
        $this->actingAs($this->holderWithAccount('Bruno Dias'));
        $before = LedgerTransaction::query()->count();

        $this->get(route('debts.show', $agreement->id))->assertNotFound();
        $this->get(route('debts.propose', $this->loan->id))->assertNotFound();
        $this->get('/dividas/acordos/999999999999999999')->assertNotFound();
        Livewire::test(Show::class, ['agreement' => $agreement->id])->assertNotFound();

        $this->assertSame([$before, AgreementStatus::Proposed], [LedgerTransaction::query()->count(), $agreement->refresh()->status]);
    }

    public function test_the_browser_cannot_change_which_agreement_is_open(): void
    {
        $screen = $this->show($this->proposeInInstallments($this->loan));

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $screen->set('agreementId', 2);
    }

    private function propose(): Testable
    {
        return Livewire::test(Propose::class, ['loan' => $this->loan->id]);
    }

    private function show(DebtAgreement $agreement): Testable
    {
        return Livewire::test(Show::class, ['agreement' => $agreement->id]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Debts;

use App\Domain\Debts\AgreementStatus;
use App\Domain\Loans\InstallmentStatus;
use App\Exceptions\Debts\DebtException;
use App\Exceptions\Loans\LoanException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\DebtAgreement;
use App\Models\DebtAgreementInstallment;
use App\Models\LedgerTransaction;
use App\Models\Loan;
use App\Models\User;
use App\Services\Bank\BusinessDate;
use App\Services\Debts\AgreementService;
use App\Services\Debts\AgreementSimulator;
use App\Services\Loans\LoanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AgreementServiceTest extends TestCase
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
    }

    public function test_the_proposals_match_the_fixed_example(): void
    {
        $cash = app(AgreementSimulator::class)->cash($this->loan);
        $this->assertSame([110000, 8000, 102000, 102000, []], [$cash->originalCents(), $cash->discountCents, $cash->totalCents(), $cash->downPaymentCents, $cash->installments]);

        $split = app(AgreementSimulator::class)->inInstallments($this->loan, 15000, 6);
        $this->assertSame([110000, 5000, 105000, 3150], [$split->originalCents(), $split->discountCents, $split->totalCents(), $split->agreementInterestCents()]);
        $this->assertSame(10500, app(AgreementSimulator::class)->minimumDownPayment($this->loan));
    }

    public function test_terms_out_of_range_explain_the_limit(): void
    {
        $this->assertRefused('A entrada vai de R$ 105,00 a R$ 1.049,94.', fn () => $this->proposeInInstallments($this->loan, 10499));
        $this->assertRefused('A entrada vai de R$ 105,00 a R$ 1.049,94.', fn () => $this->proposeInInstallments($this->loan, 104995));
        $this->assertRefused('O número de parcelas vai de 2 a 12.', fn () => $this->proposeInInstallments($this->loan, 15000, 13));
        $this->assertSame(0, DebtAgreement::query()->count());
    }

    public function test_a_loan_without_arrears_has_no_proposal(): void
    {
        $loan = $this->borrow($this->holderWithAccount('Bruno Dias'));

        $this->assertRefused('Este contrato não tem parcela em atraso.', fn () => $this->proposeCash($loan));
    }

    public function test_accepting_suspends_the_debt_and_posts_what_is_owed(): void
    {
        $this->deposit($this->marina, 20000);
        $agreement = $this->accept($this->proposeInInstallments($this->loan));

        $this->assertSame([AgreementStatus::Active, 6], [$agreement->status, $agreement->installments()->count()]);
        $this->assertSame(InstallmentStatus::Renegotiated, $this->installment($this->loan, 1)->status);
        $this->assertSame(
            ['agreements_receivable' => -105000, 'discounts_granted' => -5000, 'interest_income' => 20000, 'late_fee_income' => 10000, 'loans_receivable' => 80000],
            $this->legsOf($this->posted("agreement:{$agreement->id}:accept")),
        );
        $this->assertSame(5000, $this->cents($this->marina));
        $this->assertSame([-90000, -80000, -5000], [$this->balance('agreements_receivable'), $this->balance('loans_receivable'), $this->balance('discounts_granted')]);
    }

    public function test_accepting_twice_creates_one_agreement(): void
    {
        $this->deposit($this->marina, 50000);
        $proposal = $this->proposeInInstallments($this->loan);
        $this->accept($proposal);
        $this->accept($proposal);

        $this->assertSame([6, 35000], [DebtAgreementInstallment::query()->count(), $this->cents($this->marina)]);
        $this->assertSame(1, LedgerTransaction::query()->where('kind', 'agreement_acceptance')->count());
    }

    public function test_without_balance_for_the_down_payment_nothing_is_accepted(): void
    {
        $this->deposit($this->marina, 14999);
        $proposal = $this->proposeInInstallments($this->loan);
        $before = LedgerTransaction::query()->count();

        try {
            $this->accept($proposal);
            $this->fail('A entrada não cabia no saldo.');
        } catch (InsufficientBalanceException) {
            $this->assertSame([$before, 0, 14999], [LedgerTransaction::query()->count(), DebtAgreementInstallment::query()->count(), $this->cents($this->marina)]);
        }

        $this->assertSame([AgreementStatus::Proposed, InstallmentStatus::Overdue], [$proposal->refresh()->status, $this->installment($this->loan, 1)->status]);
    }

    public function test_the_late_interest_that_grows_until_the_acceptance_is_all_discounted(): void
    {
        $this->deposit($this->marina, 15000);
        $proposal = $this->proposeInInstallments($this->loan);
        $this->advance(2);

        $agreement = $this->accept($proposal);

        $this->assertSame([10067, 5067, -90000], [$agreement->charges_cents, $agreement->discount_cents, $this->balance('agreements_receivable')]);
        $this->assertSame('2027-05-01', $this->agreementInstallment($agreement, 1)->due_date->toDateString());
    }

    public function test_the_proposal_falls_after_its_date(): void
    {
        $this->deposit($this->marina, 15000);
        $proposal = $this->proposeInInstallments($this->loan);
        $this->advance(3);

        $this->assertRefused('Esta proposta valeu até 03/04/2027. Peça outra na tela de dívidas.', fn () => $this->accept($proposal));
    }

    public function test_the_proposal_falls_when_a_covered_installment_is_paid(): void
    {
        $this->deposit($this->marina, 200000);
        $proposal = $this->proposeInInstallments($this->loan);
        app(LoanService::class)->pay($this->installment($this->loan, 1));

        $this->assertRefused('Esta proposta caiu', fn () => $this->accept($proposal));
        $this->assertSame(90000, $this->cents($this->marina));
    }

    public function test_two_proposals_for_the_same_debt_do_not_become_two_agreements(): void
    {
        $this->deposit($this->marina, 200000);
        [$first, $second] = [$this->proposeInInstallments($this->loan), $this->proposeCash($this->loan)];
        $this->accept($first);

        $this->assertRefused('Esta proposta caiu', fn () => $this->accept($second));
    }

    public function test_the_renegotiated_debt_stops_charging_and_does_not_block_a_new_loan(): void
    {
        $this->deposit($this->marina, 60000);
        $this->accept($this->proposeInInstallments($this->loan));
        $before = $this->installment($this->loan, 1)->getAttributes();
        $this->advance(40);

        $this->assertSame($before, $this->installment($this->loan, 1)->getAttributes());
        $this->assertSame('Esta parcela está num acordo. Pague pela tela do acordo.', $this->refusal(LoanException::class, fn () => app(LoanService::class)->pay($this->installment($this->loan, 1))));
        $this->borrow($this->marina, 100000);
    }

    public function test_the_fulfilled_agreement_ends_the_debt_and_keeps_the_discount(): void
    {
        $this->deposit($this->marina, 200000);
        $agreement = $this->accept($this->proposeInInstallments($this->loan));
        $this->advance(200);

        $this->assertSame(AgreementStatus::Fulfilled, $agreement->refresh()->status);
        $this->assertSame('2027-10-01', $agreement->closed_on?->toDateString());
        $this->assertSame([0, -5000], [$this->balance('agreements_receivable'), $this->balance('discounts_granted')]);
        $this->assertSame(200000 - 105000 - 3150, $this->cents($this->marina));

        $installment = $this->installment($this->loan, 1);
        $this->assertSame([InstallmentStatus::Paid, 80000, 20000], [$installment->status, $installment->paid_amortization_cents, $installment->paid_interest_cents]);
        $this->assertSame('Esta parcela já foi paga, pelo acordo.', $this->refusal(LoanException::class, fn () => app(LoanService::class)->pay($installment)));
    }

    public function test_cash_ends_the_debt_and_the_loan_at_once(): void
    {
        $this->deposit($this->marina, 300000);
        $this->installment($this->loan, 2)->forceFill(['status' => InstallmentStatus::Overdue, 'late_since' => app(BusinessDate::class)->today(), 'interest_cents' => 2320])->save();

        $agreement = $this->accept($this->proposeCash($this->loan));

        $this->assertSame([AgreementStatus::Fulfilled, 184320, 8000], [$agreement->status, $agreement->down_payment_cents, $agreement->discount_cents]);
        $this->assertSame([0, 0], [$this->balance('agreements_receivable'), $this->balance('loans_receivable')]);
        $this->assertNotNull($this->loan->refresh()->settled_on);
    }

    public function test_an_agreement_installment_is_not_paid_before_its_date_nor_twice(): void
    {
        $this->deposit($this->marina, 15000);
        $agreement = $this->accept($this->proposeInInstallments($this->loan));
        $first = $this->agreementInstallment($agreement, 1);

        $this->assertRefused('Esta parcela só pode ser paga a partir de 01/05/2027.', fn () => app(AgreementService::class)->pay($first));

        $this->advance(31);
        $this->deposit($this->marina, 50000);
        $payment = app(AgreementService::class)->pay($first);

        $this->assertSame($payment->id, app(AgreementService::class)->pay($first)->id);
        $this->assertSame(50000 - 15900, $this->cents($this->marina));
        $this->assertSame(['agreements_receivable' => 15000, "customer:{$this->walletOf($this->marina)->id}" => -15900, 'interest_income' => 900], $this->legsOf($payment));
    }

    private function assertRefused(string $message, callable $operation): void
    {
        $this->assertStringStartsWith($message, $this->refusal(DebtException::class, $operation));
    }

    /**
     * @param  class-string  $exception
     */
    private function refusal(string $exception, callable $operation): string
    {
        try {
            $operation();
        } catch (DebtException|LoanException $refusal) {
            $this->assertInstanceOf($exception, $refusal);

            return $refusal->getMessage();
        }

        $this->fail('A operação devia ter sido recusada.');
    }
}

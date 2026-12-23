<?php

declare(strict_types=1);

namespace Tests\Feature\Debts;

use App\Domain\Debts\AgreementStatus;
use App\Domain\Loans\InstallmentStatus;
use App\Events\BusinessDayStarted;
use App\Models\DebtAgreement;
use App\Models\LedgerTransaction;
use App\Models\Loan;
use App\Models\User;
use App\Services\Bank\BusinessDate;
use App\Services\Loans\LoanService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AgreementBreakTest extends TestCase
{
    use RefreshDatabase;
    use WithAgreements;

    private User $marina;

    private Loan $loan;

    /**
     * Aceite em 01/04/2027. As parcelas do acordo vencem no dia 1 de cada mês, a primeira 30 dias depois.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['debts.monthly_rate_ppm' => 0]);
        $this->startOn('2027-04-01');
        $this->marina = $this->holderWithAccount();
        $this->loan = $this->loanOfTheExample($this->marina);
    }

    public function test_the_example_of_the_architecture_entry_by_entry(): void
    {
        $agreement = $this->acceptedWith(30000);
        $this->advance(68);

        $customer = "customer:{$this->walletOf($this->marina)->id}";
        $this->assertEntries("agreement:{$agreement->id}:accept", ['agreements_receivable' => -105000, 'loans_receivable' => 80000, 'interest_income' => 20000, 'late_fee_income' => 10000, 'discounts_granted' => -5000]);
        $this->assertEntries("agreement:{$agreement->id}:down-payment", ['agreements_receivable' => 15000, $customer => -15000]);
        $this->assertEntries("agreement-installment:{$this->agreementInstallment($agreement, 1)->id}:payment", ['agreements_receivable' => 15000, $customer => -15000]);
        $this->assertEntries("agreement:{$agreement->id}:break", ['agreements_receivable' => 75000, 'loans_receivable' => -80000, 'interest_income' => -950, 'late_fee_income' => 950, 'discounts_granted' => 5000]);
        $this->assertSame($agreement->refresh()->ledger_transaction_id, $this->posted("agreement:{$agreement->id}:break")->reverses_id);

        $installment = $this->installment($this->loan, 1);
        $this->assertSame([InstallmentStatus::Overdue, 10950, 19050, 0], [$installment->status, $installment->paid_charges_cents, $installment->paid_interest_cents, $installment->paid_amortization_cents]);
        $this->assertSame(81760, $installment->debt()->remainingOn(CarbonImmutable::parse('2027-05-31')));
        $this->assertSame([0, 0, -160000, 19050, 10950], $this->balances());
    }

    /**
     * A segunda parcela vence na terça 01/06; cinco dias depois é domingo, e a segunda-feira ainda vale.
     */
    public function test_it_breaks_on_the_right_day_and_only_once(): void
    {
        $agreement = $this->acceptedWith(30000);
        $this->advance(67);
        $this->assertSame(AgreementStatus::Active, $agreement->refresh()->status);

        $this->advance(1);
        $this->assertSame([AgreementStatus::Broken, '2027-06-08'], [$agreement->refresh()->status, $agreement->closed_on?->toDateString()]);
        $this->assertSame('A parcela 2, de 01/06/2027, não foi paga até 07/06/2027.', $agreement->break_reason);

        $before = $this->installment($this->loan, 1)->getAttributes();
        BusinessDayStarted::dispatch(app(BusinessDate::class)->today());
        $this->advance(5);

        $this->assertSame($before, $this->installment($this->loan, 1)->getAttributes());
        $this->assertSame(1, LedgerTransaction::query()->where('kind', 'agreement_break')->count());
    }

    public function test_the_balance_that_arrives_in_the_tolerance_saves_the_agreement(): void
    {
        $agreement = $this->acceptedWith(30000);
        $this->advance(66);
        $this->deposit($this->marina, 15000);
        $this->advance(5);

        $this->assertSame([AgreementStatus::Active, '2027-06-07'], [$agreement->refresh()->status, $this->agreementInstallment($agreement, 2)->paid_on?->toDateString()]);
    }

    /**
     * Encargos de R$ 200,00 e só a entrada de R$ 110,00 paga: a base não muda, e a mora corre como se não houvesse acordo.
     */
    public function test_a_payment_smaller_than_the_charges_abates_only_charges(): void
    {
        $this->installment($this->loan, 1)->forceFill(['late_fee_cents' => 20000])->save();
        $agreement = $this->acceptedWith(11000, 11000);
        $this->advance(40);

        $this->assertSame(AgreementStatus::Broken, $agreement->refresh()->status);
        $installment = $this->installment($this->loan, 1);
        $this->assertSame([11000, 0, 0], [$installment->paid_charges_cents, $installment->paid_interest_cents, $installment->paid_amortization_cents]);
        $this->assertSame('2027-04-01', $installment->late_since?->toDateString());
        $this->assertSame([0, 0, -160000, 0, 11000], $this->balances());
        $this->assertSame(100000 + 20000 + 1333 - 11000, $installment->debt()->remainingOn(app(BusinessDate::class)->today()));
    }

    public function test_a_payment_larger_than_charges_and_interest_reaches_the_amortization(): void
    {
        $agreement = $this->acceptedWith(50000, 50000);
        $this->advance(40);

        $this->assertSame(AgreementStatus::Broken, $agreement->refresh()->status);
        $installment = $this->installment($this->loan, 1);
        $this->assertSame([10000, 20000, 20000], [$installment->paid_charges_cents, $installment->paid_interest_cents, $installment->paid_amortization_cents]);
        $this->assertSame([0, 0, -140000, 20000, 10000], $this->balances());
    }

    /**
     * Com 1% ao mês, a primeira parcela leva R$ 9,00 de juros do acordo, que também abatem a dívida.
     */
    public function test_the_interest_of_the_agreement_abates_too(): void
    {
        config(['debts.monthly_rate_ppm' => 10000]);
        $agreement = $this->acceptedWith(30900);
        $this->advance(68);

        $installment = $this->installment($this->loan, 1);
        $this->assertSame([10950, 19950, 0], [$installment->paid_charges_cents, $installment->paid_interest_cents, $installment->paid_amortization_cents]);
        $this->assertEntries("agreement:{$agreement->id}:break", ['agreements_receivable' => 75000, 'loans_receivable' => -80000, 'interest_income' => -950, 'late_fee_income' => 950, 'discounts_granted' => 5000]);
        $this->assertSame([0, 0, -160000, 19950, 10950], $this->balances());
    }

    public function test_the_partially_paid_installment_is_settled_for_what_is_left(): void
    {
        $this->acceptedWith(30000);
        $this->advance(68);
        $this->deposit($this->marina, 200000);

        app(LoanService::class)->pay($this->installment($this->loan, 1));

        $installment = $this->installment($this->loan, 1);
        $this->assertSame([InstallmentStatus::Paid, 80000, 20000], [$installment->status, $installment->paid_amortization_cents, $installment->paid_interest_cents]);
        $this->assertSame(200000 - 80950 - 1025, $this->cents($this->marina));
        $this->assertSame([0, 0, -80000, 20000, 11975], $this->balances());
    }

    public function test_the_broken_debt_can_enter_a_new_agreement(): void
    {
        $this->acceptedWith(30000);
        $this->advance(68);
        $this->deposit($this->marina, 200000);

        $second = $this->accept($this->proposeCash($this->loan));

        $this->assertSame([AgreementStatus::Fulfilled, 80000, 950, 1025, 820], [$second->status, $second->amortization_cents, $second->interest_cents, $second->charges_cents, $second->discount_cents]);
        $this->assertSame([0, -820, -80000], array_slice($this->balances(), 0, 3));
        $this->assertSame(200000 - 80000 - 950 - 205, $this->cents($this->marina));
        $this->assertSame(InstallmentStatus::Paid, $this->installment($this->loan, 1)->status);
    }

    /**
     * Só chega aqui com taxa fora da vendida: a pessoa pagou a mais que a dívida, e a sobra volta para a conta dela.
     */
    public function test_what_passes_the_debt_goes_back_to_the_person(): void
    {
        config(['debts.monthly_rate_ppm' => 200000]);
        $agreement = $this->acceptedWith(105000 + 18000 + 15000 + 12000 + 9000 + 6000 - 15000);
        $this->advance(190);

        $this->assertSame(AgreementStatus::Broken, $agreement->refresh()->status);
        $installment = $this->installment($this->loan, 1);
        $this->assertSame(InstallmentStatus::Paid, $installment->status);
        $this->assertSame([0, 0, -80000], array_slice($this->balances(), 0, 3));
        $this->assertSame(150000 - 100000 - $installment->paid_charges_cents, $this->cents($this->marina));
        $this->assertGreaterThan(0, $this->cents($this->marina));
    }

    private function acceptedWith(int $balanceCents, int $downPaymentCents = 15000): DebtAgreement
    {
        $this->deposit($this->marina, $balanceCents);

        return $this->accept($this->proposeInInstallments($this->loan, $downPaymentCents));
    }

    /**
     * @return list<int>
     */
    private function balances(): array
    {
        return array_map(fn (string $code): int => $this->balance($code), ['agreements_receivable', 'discounts_granted', 'loans_receivable', 'interest_income', 'late_fee_income']);
    }

    /**
     * @param  array<string, int>  $legs
     */
    private function assertEntries(string $key, array $legs): void
    {
        ksort($legs);
        $this->assertSame($legs, $this->legsOf($this->posted($key)));
        $this->assertSame(0, array_sum($legs));
    }
}

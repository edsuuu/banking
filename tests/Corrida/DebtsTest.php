<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Domain\Debts\AgreementStatus;
use App\Domain\Loans\InstallmentStatus;
use App\Models\DebtAgreement;
use App\Models\DebtAgreementInstallment;
use App\Models\LedgerTransaction;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Corrida\Scenarios\Debts\AcceptAgreement;
use Tests\Corrida\Scenarios\Debts\BreakAgreement;
use Tests\Corrida\Scenarios\Debts\PayAgreementInstallment;
use Tests\Corrida\Scenarios\Debts\ProposeAgreement;
use Tests\Feature\Debts\WithAgreements;

final class DebtsTest extends RaceTestCase
{
    use WithAgreements;

    private const int PROCESSES = 20;

    private User $marina;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->marina = $this->holderWithAccount();
        $this->loan = $this->loanOfTheExample($this->marina);
        $this->deposit($this->marina, 500000);
    }

    public function test_two_proposals_accepted_by_twenty_processes_become_one_agreement(): void
    {
        $ids = [$this->proposeInInstallments($this->loan)->id, $this->proposeInInstallments($this->loan, 20000)->id];

        $outcomes = $this->outcomes($this->race(AcceptAgreement::class, self::PROCESSES, ['agreement_ids' => $ids]));

        $this->assertEquals(['aceitou' => 10, 'recusado' => 10], $outcomes);
        $accepted = DebtAgreement::query()->where('status', AgreementStatus::Active)->sole();
        $this->assertSame([6, 500000 - $accepted->down_payment_cents], [DebtAgreementInstallment::query()->count(), $this->cents($this->marina)]);
        $this->assertSame(1, LedgerTransaction::query()->where('kind', 'agreement_acceptance')->count());
        $this->assertLedgerCloses();
    }

    public function test_accepting_waits_for_the_customer_without_holding_another_account(): void
    {
        $agreement = $this->proposeInInstallments($this->loan);

        $result = $this->waitingFor("customer:{$this->loan->wallet_id}", AcceptAgreement::class, ['agreement_ids' => [$agreement->id]]);

        $this->assertSame(['outcome' => 'aceitou'], $result);
        $this->assertLedgerCloses();
    }

    public function test_proposing_waits_for_the_customer_without_holding_the_loan(): void
    {
        $result = $this->waitingFor("customer:{$this->loan->wallet_id}", ProposeAgreement::class, ['loan_id' => $this->loan->id]);

        $this->assertSame(['outcome' => 'propôs'], $result);
        $this->assertSame(1, DebtAgreement::query()->sole()->debts()->count());
    }

    public function test_the_debt_is_paid_or_renegotiated_but_never_both(): void
    {
        $agreement = $this->proposeInInstallments($this->loan);
        $installment = $this->installment($this->loan, 1);

        $this->race(AcceptAgreement::class, self::PROCESSES, ['agreement_ids' => [$agreement->id], 'loan_installment_id' => $installment->id]);

        $isPaid = $installment->refresh()->status === InstallmentStatus::Paid;
        $this->assertSame($isPaid ? AgreementStatus::Proposed : AgreementStatus::Active, $agreement->refresh()->status);
        $this->assertSame(500000 - ($isPaid ? 110000 : 15000), $this->cents($this->marina));
        $this->assertLedgerCloses();
    }

    public function test_the_last_two_installments_paid_together_fulfill_the_agreement(): void
    {
        $agreement = $this->accept($this->proposeInInstallments($this->loan, 15000, 2));
        DB::table('debt_agreement_installments')->update(['due_date' => today()]);

        $results = $this->race(PayAgreementInstallment::class, self::PROCESSES, ['installment_ids' => $agreement->installments()->pluck('id')->all()]);

        $this->assertSame(['paga' => self::PROCESSES], $this->outcomes($results));
        $this->assertSame([AgreementStatus::Fulfilled, 0], [$agreement->refresh()->status, $this->balance('agreements_receivable')]);
        $this->assertSame([InstallmentStatus::Paid, 2], [$this->installment($this->loan, 1)->status, LedgerTransaction::query()->where('kind', 'agreement_installment')->count()]);
        $this->assertSame(500000 - 105000 - 1350, $this->cents($this->marina));
        $this->assertLedgerCloses();
    }

    /**
     * Quem chega primeiro decide: ou a parcela foi paga e o acordo segue, ou ele quebrou uma vez só e nada mais entra.
     */
    public function test_breaking_and_paying_at_the_same_time_never_mix(): void
    {
        $agreement = $this->accept($this->proposeInInstallments($this->loan));
        DB::table('debt_agreement_installments')->where('number', 1)->update(['due_date' => today()->subDays(30)]);

        $this->race(BreakAgreement::class, self::PROCESSES, ['agreement_id' => $agreement->id, 'installment_id' => $this->agreementInstallment($agreement, 1)->id]);

        $isBroken = $agreement->refresh()->status === AgreementStatus::Broken;
        $this->assertSame($isBroken ? 1 : 0, LedgerTransaction::query()->where('kind', 'agreement_break')->count());
        $this->assertSame($isBroken ? 0 : 1, LedgerTransaction::query()->where('kind', 'agreement_installment')->count());
        $this->assertSame($isBroken ? 0 : -75000, $this->balance('agreements_receivable'));
        $this->assertSame($isBroken ? 0 : -5000, $this->balance('discounts_granted'));
        $this->assertLedgerCloses();
    }
}

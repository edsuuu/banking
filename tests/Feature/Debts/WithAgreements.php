<?php

declare(strict_types=1);

namespace Tests\Feature\Debts;

use App\Domain\Loans\AmortizationSystem;
use App\Domain\Loans\InstallmentStatus;
use App\Models\DebtAgreement;
use App\Models\DebtAgreementInstallment;
use App\Models\LedgerTransaction;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\User;
use App\Services\Bank\BusinessDate;
use App\Services\Debts\AgreementService;
use App\Services\Debts\AgreementSimulator;
use Tests\Feature\Loans\WithLoans;

trait WithAgreements
{
    use WithLoans;

    /**
     * O exemplo da arquitetura: uma parcela em atraso com R$ 800,00 de amortização, R$ 200,00 de juros e R$ 100,00 de
     * encargos hoje. A outra parcela do contrato vence depois de tudo.
     */
    protected function loanOfTheExample(User $user): Loan
    {
        $loan = $this->borrow($user, 160000, 2, AmortizationSystem::Sac);
        LoanInstallment::query()->where('loan_id', $loan->id)->update(['due_date' => app(BusinessDate::class)->today()->addYears(5)]);
        LoanInstallment::query()->where('loan_id', $loan->id)->where('number', 1)->update([
            'status' => InstallmentStatus::Overdue,
            'interest_cents' => 20000,
            'late_fee_cents' => 10000,
            'late_since' => app(BusinessDate::class)->today(),
            'due_date' => app(BusinessDate::class)->today(),
        ]);
        $this->emptyAccount($user);

        return $loan;
    }

    protected function proposeInInstallments(Loan $loan, int $downPaymentCents = 15000, int $installments = 6): DebtAgreement
    {
        return app(AgreementService::class)->propose($loan, app(AgreementSimulator::class)->inInstallments($loan, $downPaymentCents, $installments));
    }

    protected function proposeCash(Loan $loan): DebtAgreement
    {
        return app(AgreementService::class)->propose($loan, app(AgreementSimulator::class)->cash($loan));
    }

    protected function accept(DebtAgreement $agreement): DebtAgreement
    {
        return app(AgreementService::class)->accept($agreement);
    }

    protected function agreementInstallment(DebtAgreement $agreement, int $number): DebtAgreementInstallment
    {
        return DebtAgreementInstallment::query()->where('debt_agreement_id', $agreement->id)->where('number', $number)->sole();
    }

    protected function posted(string $key): LedgerTransaction
    {
        return LedgerTransaction::query()->where('idempotency_key', $key)->sole();
    }
}

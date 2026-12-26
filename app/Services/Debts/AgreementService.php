<?php

declare(strict_types=1);

namespace App\Services\Debts;

use App\Domain\Debts\AgreementQuote;
use App\Domain\Debts\AgreementStatus;
use App\Domain\Debts\PaymentImputation;
use App\Domain\Ledger\Posting;
use App\Domain\Loans\InstallmentDebt;
use App\Domain\Loans\InstallmentStatus;
use App\Exceptions\Debts\DebtException;
use App\Exceptions\Wallet\WalletException;
use App\Models\DebtAgreement;
use App\Models\DebtAgreementInstallment;
use App\Models\LedgerAccount;
use App\Models\LedgerTransaction;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Services\Bank\BusinessDate;
use App\Services\Ledger\LedgerService;
use App\Services\Loans\LoanService;
use Illuminate\Support\Facades\DB;

/**
 * O acordo não troca a dívida: as parcelas originais ficam suspensas e voltam se ele quebrar. Aceitar, pagar e quebrar
 * travam antes a linha do acordo, então só um deles acontece por vez.
 */
final readonly class AgreementService
{
    public function __construct(
        private LedgerService $ledger,
        private BusinessDate $businessDate,
        private AgreementSimulator $simulator,
        private LoanService $loans,
    ) {}

    /**
     * Guarda a proposta com data e valores: até a validade, ela é aceita como foi feita. Não mexe na dívida.
     */
    public function propose(Loan $loan, AgreementQuote $quote): DebtAgreement
    {
        $today = $this->businessDate->today();

        return DB::transaction(function () use ($loan, $quote, $today): DebtAgreement {
            // Gravar a proposta trava o empréstimo e depois as parcelas. O pagamento, que trava ao contrário, espera antes na conta do cliente.
            LedgerAccount::query()->where('code', "customer:{$loan->wallet_id}")->lockForUpdate()->value('id');
            $agreement = DebtAgreement::query()->create([
                'loan_id' => $loan->id,
                'status' => AgreementStatus::Proposed,
                'amortization_cents' => $quote->amortizationCents,
                'interest_cents' => $quote->interestCents,
                'charges_cents' => $quote->chargesCents,
                'discount_cents' => $quote->discountCents,
                'down_payment_cents' => $quote->downPaymentCents,
                'installment_count' => count($quote->installments),
                'monthly_rate_ppm' => $quote->monthlyRatePpm,
                'effective_cost_ppm' => $quote->effectiveCostPpm(),
                'tolerance_days' => config('debts.tolerance_days'),
                'proposed_on' => $today,
                'valid_until' => $today->addDays((int) config('debts.offer_valid_days')),
            ]);
            $agreement->debts()->attach($this->simulator->overdueOf($loan)->modelKeys());

            return $agreement;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * A entrada sai do saldo na mesma transação: sem saldo, nada é aceito.
     *
     * @throws WalletException
     */
    public function accept(DebtAgreement $agreement): DebtAgreement
    {
        return DB::transaction(function () use ($agreement): DebtAgreement {
            $agreement = $this->locked($agreement->id);

            if ($agreement->status !== AgreementStatus::Proposed) {
                return $agreement;
            }

            $this->assertStands($agreement);

            $quote = $agreement->quoteOn($this->businessDate->today());
            $name = $agreement->identifier();
            // O primeiro lançamento só mexe em contas do banco. Sem travar antes a do cliente, o aceite e uma contratação se travam.
            LedgerAccount::query()->where('code', "customer:{$agreement->loan->wallet_id}")->lockForUpdate()->value('id');
            $acceptance = $this->ledger->post("agreement:{$agreement->id}:accept", 'agreement_acceptance', $this->posting([
                'agreements_receivable' => -$quote->totalCents(),
                'loans_receivable' => $quote->amortizationCents,
                'interest_income' => $quote->interestCents,
                'late_fee_income' => $quote->chargesCents,
                'discounts_granted' => -$quote->discountCents,
            ], "Acordo {$name}"));
            $this->ledger->post("agreement:{$agreement->id}:down-payment", 'agreement_down_payment', $this->posting([
                "customer:{$agreement->loan->wallet_id}" => -$quote->downPaymentCents,
                'agreements_receivable' => $quote->downPaymentCents,
            ], $quote->installments === [] ? "Acordo {$name}, à vista" : "Entrada do acordo {$name}"));

            $this->suspend($agreement);

            $agreement->installments()->createMany($quote->installments);
            $agreement->update([
                'status' => AgreementStatus::Active,
                'ledger_transaction_id' => $acceptance->id,
                'charges_cents' => $quote->chargesCents,
                'discount_cents' => $quote->discountCents,
            ]);
            $this->fulfillWhenPaid($agreement);

            return $agreement;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Serve ao botão e ao débito automático.
     *
     * @throws WalletException
     */
    public function pay(DebtAgreementInstallment $installment): LedgerTransaction
    {
        return DB::transaction(function () use ($installment): LedgerTransaction {
            $agreement = $this->locked($installment->debt_agreement_id);
            $installment = DebtAgreementInstallment::query()->with('payment')->findOrFail($installment->id);

            if (! is_null($installment->payment)) {
                return $installment->payment;
            }

            $today = $this->businessDate->today();

            if ($agreement->status !== AgreementStatus::Active) {
                throw new DebtException('Este acordo não está mais em vigor. Pague pela tela do empréstimo.');
            }

            if ($installment->due_date->greaterThan($today)) {
                throw new DebtException("Esta parcela só pode ser paga a partir de {$installment->due_date->format('d/m/Y')}.");
            }

            $transaction = $this->ledger->post("agreement-installment:{$installment->id}:payment", 'agreement_installment', $this->posting([
                "customer:{$agreement->loan->wallet_id}" => -$installment->totalCents(),
                'agreements_receivable' => $installment->principal_cents,
                'interest_income' => $installment->interest_cents,
            ], "Parcela {$installment->number} do acordo {$agreement->identifier()}"));

            $installment->update(['ledger_transaction_id' => $transaction->id, 'paid_on' => $today]);
            $this->fulfillWhenPaid($agreement);

            return $transaction;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Desfaz o aceito por lançamento novo e refaz a conta como se o acordo não tivesse existido: a mora do período
     * volta, e cada pagamento abate a dívida original na data em que foi feito.
     *
     * @throws WalletException
     */
    public function breakWhenOverdue(DebtAgreement $agreement): void
    {
        DB::transaction(function () use ($agreement): void {
            $agreement = $this->locked($agreement->id);
            $today = $this->businessDate->today();
            $missed = $agreement->installments->first(fn (DebtAgreementInstallment $installment): bool => is_null($installment->paid_on)
                && $today->greaterThan($agreement->graceUntil($installment->due_date)));

            if ($agreement->status !== AgreementStatus::Active || is_null($missed)) {
                return;
            }

            $debts = array_values($agreement->debts->map(fn (LoanInstallment $installment): InstallmentDebt => $installment->debt())->all());
            $chargesPaidBefore = $agreement->debts->sum('paid_charges_cents');
            $leftover = PaymentImputation::apply($debts, $agreement->payments());
            $sum = fn (callable $part): int => array_sum(array_map($part, $debts));

            $this->ledger->post("agreement:{$agreement->id}:break", 'agreement_break', $this->posting([
                'agreements_receivable' => $agreement->installments->whereNull('paid_on')->sum('principal_cents'),
                'discounts_granted' => $agreement->discount_cents,
                'loans_receivable' => -$sum(fn (InstallmentDebt $debt): int => $debt->amortization()),
                'interest_income' => -$sum(fn (InstallmentDebt $debt): int => $debt->interest()) - $agreement->installments->whereNotNull('paid_on')->sum('interest_cents'),
                'late_fee_income' => $sum(fn (InstallmentDebt $debt): int => $debt->paidChargesCents) - $chargesPaidBefore - $agreement->charges_cents,
                "customer:{$agreement->loan->wallet_id}" => $leftover,
            ], "Quebra do acordo {$agreement->identifier()}"), [], $agreement->ledger_transaction_id);

            foreach ($agreement->debts as $index => $installment) {
                $this->resume($installment, $debts[$index]);
            }

            $agreement->update([
                'status' => AgreementStatus::Broken,
                'closed_on' => $today,
                'break_reason' => "A parcela {$missed->number}, de {$missed->due_date->format('d/m/Y')}, não foi paga até {$agreement->graceUntil($missed->due_date)->format('d/m/Y')}.",
            ]);
            $this->loans->settleWhenPaid($agreement->loan_id);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    private function locked(int $agreementId): DebtAgreement
    {
        return DebtAgreement::query()->with(['loan', 'debts.loan', 'installments', 'acceptance'])->lockForUpdate()->findOrFail($agreementId);
    }

    /**
     * @throws DebtException
     */
    private function assertStands(DebtAgreement $agreement): void
    {
        if ($this->businessDate->today()->greaterThan($agreement->valid_until)) {
            throw new DebtException("Esta proposta valeu até {$agreement->valid_until->format('d/m/Y')}. Peça outra na tela de dívidas.");
        }

        if (! $agreement->stillCoversTheDebt()) {
            throw new DebtException('Esta proposta caiu: uma das parcelas dela foi paga ou entrou em outro acordo. Peça outra na tela de dívidas.');
        }
    }

    /**
     * Crédito é positivo e débito é negativo. Conta com valor zero fica fora do lançamento.
     *
     * @param  array<string, int>  $legs
     */
    private function posting(array $legs, string $memo): Posting
    {
        $posting = new Posting;

        foreach (array_filter($legs) as $account => $cents) {
            $posting = $cents > 0 ? $posting->credit($account, $cents, $memo) : $posting->debit($account, -$cents, $memo);
        }

        return $posting;
    }

    /**
     * Tira as parcelas originais da rotina de atraso.
     *
     * @throws DebtException
     */
    private function suspend(DebtAgreement $agreement): void
    {
        $suspended = LoanInstallment::query()->whereKey($agreement->debts->modelKeys())
            ->where('status', InstallmentStatus::Overdue)
            ->update(['status' => InstallmentStatus::Renegotiated]);

        if ($suspended !== $agreement->debts->count()) {
            throw new DebtException('Uma das parcelas mudou de situação agora há pouco. Peça outra proposta na tela de dívidas.');
        }
    }

    private function resume(LoanInstallment $installment, InstallmentDebt $debt): void
    {
        $isPaid = $debt->amortization() + $debt->interest() === 0;

        LoanInstallment::query()->whereKey($installment->id)->update([
            ...LoanInstallment::columnsOf($debt),
            'status' => $isPaid ? InstallmentStatus::Paid : InstallmentStatus::Overdue,
            'paid_on' => $isPaid ? $this->businessDate->today() : null,
        ]);
    }

    private function fulfillWhenPaid(DebtAgreement $agreement): void
    {
        if ($agreement->installments()->whereNull('paid_on')->exists()) {
            return;
        }

        $today = $this->businessDate->today();

        LoanInstallment::query()->whereKey($agreement->debts->modelKeys())->update([
            'status' => InstallmentStatus::Paid,
            'paid_amortization_cents' => DB::raw('amortization_cents'),
            'paid_interest_cents' => DB::raw('interest_cents'),
            'paid_on' => $today,
        ]);
        $agreement->update(['status' => AgreementStatus::Fulfilled, 'closed_on' => $today]);
        $this->loans->settleWhenPaid($agreement->loan_id);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Loans;

use App\Domain\Ledger\Posting;
use App\Domain\Loans\AmortizationSystem;
use App\Domain\Loans\InstallmentStatus;
use App\Domain\Loans\LateCharges;
use App\Domain\Loans\LoanQuote;
use App\Domain\Money;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Loans\LoanException;
use App\Exceptions\Wallet\WalletException;
use App\Models\LedgerTransaction;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Wallet;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\RecentConfirmation;
use App\Services\Ledger\LedgerService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final readonly class LoanService
{
    private const string CHANGED = 'Esta parcela mudou de situação agora há pouco. Abra o contrato de novo.';

    public function __construct(
        private LedgerService $ledger,
        private BusinessDate $businessDate,
        private LoanSimulator $simulator,
    ) {}

    /**
     * O limite e o atraso são conferidos depois do lançamento, que trava a conta do cliente: duas contratações
     * juntas passam uma por vez, e a segunda já enxerga a primeira.
     *
     * @throws WalletException
     */
    public function contract(
        Wallet $wallet,
        AmortizationSystem $system,
        int $principalCents,
        int $installments,
        string $key,
        RecentConfirmation $confirmation
    ): Loan {
        if (! $this->isForPerson($wallet)) {
            throw new LoanException('Nesta versão, o empréstimo é só para conta de pessoa física.');
        }

        $quote = $this->simulator->simulate($system, $principalCents, $installments);

        $ledgerKey = "loan-contract:{$wallet->id}:{$key}";

        return DB::transaction(function () use ($wallet, $quote, $ledgerKey): Loan {
            // O IOF muda com o dia: o pedido repetido é reconhecido pelo que a pessoa escolheu, não pelos valores.
            $sent = $this->alreadyContracted($ledgerKey, $quote);

            if (! is_null($sent)) {
                return $sent;
            }

            $transaction = $this->ledger->post($ledgerKey, 'loan_disbursement', (new Posting)
                ->debit('loans_receivable', $quote->principalCents, 'Empréstimo contratado')
                ->credit("customer:{$wallet->id}", $quote->netCents(), 'Empréstimo contratado, já sem o IOF')
                ->credit('iof_payable', $quote->iofCents(), 'IOF do empréstimo'), [
                    'system' => $quote->system->value,
                    'installments' => count($quote->installments),
                ]);

            if (! $transaction->wasRecentlyCreated) {
                return Loan::query()->where('ledger_transaction_id', $transaction->id)->sole();
            }

            $this->assertCanBorrow($wallet, $quote->principalCents);

            return $this->register($wallet, $quote, $transaction);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Paga o que falta da parcela: encargos até hoje, juros e amortização. Serve ao botão e ao débito automático.
     *
     * @throws WalletException
     */
    public function pay(LoanInstallment $installment): LedgerTransaction
    {
        return DB::transaction(function () use ($installment): LedgerTransaction {
            $installment = LoanInstallment::query()->with(['loan', 'payment'])->findOrFail($installment->id);

            if (! is_null($installment->payment)) {
                return $installment->payment;
            }

            $today = $this->businessDate->today();
            $this->assertPayable($installment);

            $debt = $installment->debt();
            $legs = ['loans_receivable' => $debt->amortization(), 'interest_income' => $debt->interest(), 'late_fee_income' => $debt->chargesOn($today)];
            $memo = "Parcela {$installment->number} do empréstimo {$installment->loan->identifier()}";
            $posting = (new Posting)->debit("customer:{$installment->loan->wallet_id}", array_sum($legs), $memo);

            foreach (array_filter($legs) as $account => $cents) {
                $posting = $posting->credit($account, $cents, $memo);
            }

            try {
                $transaction = $this->ledger->post("loan-installment:{$installment->id}:payment", 'loan_installment', $posting);
            } catch (IdempotencyConflictException) {
                // A chave é só desta parcela: outro pagamento entrou depois da leitura, com a multa ou a mora de outro dia.
                throw new LoanException(self::CHANGED);
            }

            if (! $transaction->wasRecentlyCreated) {
                return $transaction;
            }

            $debt->pay(array_sum($legs), $today);

            $updated = LoanInstallment::query()->whereKey($installment->id)->where('status', $installment->status)->update([
                ...LoanInstallment::columnsOf($debt),
                'status' => InstallmentStatus::Paid,
                'ledger_transaction_id' => $transaction->id,
                'paid_on' => $today,
            ]);

            if ($updated !== 1) {
                throw new LoanException(self::CHANGED);
            }

            $this->settleWhenPaid($installment->loan_id);

            return $transaction;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * A multa entra uma vez, com o valor da parcela inteira. A mora corre do vencimento e é calculada na leitura.
     */
    public function markOverdue(LoanInstallment $installment): void
    {
        LoanInstallment::query()->whereKey($installment->id)->where('status', InstallmentStatus::Open)->update([
            'status' => InstallmentStatus::Overdue,
            'late_fee_cents' => LateCharges::fee($installment->totalCents(), $installment->loan->late_fee_ppm),
            'late_since' => $installment->due_date,
        ]);
    }

    public function settleWhenPaid(int $loanId): void
    {
        Loan::query()->whereKey($loanId)->whereNull('settled_on')
            ->whereDoesntHave('installments', fn (Builder $query): Builder => $query->where('status', '!=', InstallmentStatus::Paid))
            ->update(['settled_on' => $this->businessDate->today()]);
    }

    public function availableLimit(Wallet $wallet): int
    {
        return $this->limitLeft($this->unpaidOf($wallet)->get());
    }

    public function isForPerson(Wallet $wallet): bool
    {
        return ! $wallet->business->isCompany();
    }

    /**
     * @throws IdempotencyConflictException
     */
    private function alreadyContracted(string $ledgerKey, LoanQuote $quote): ?Loan
    {
        $loan = Loan::query()->withCount('installments')
            ->whereIn('ledger_transaction_id', LedgerTransaction::query()->where('idempotency_key', $ledgerKey)->select('id'))
            ->first();

        if (is_null($loan)) {
            return null;
        }

        if ([$loan->system, $loan->principal_cents, (int) $loan->getAttribute('installments_count')] !== [$quote->system, $quote->principalCents, count($quote->installments)]) {
            throw new IdempotencyConflictException($ledgerKey);
        }

        return $loan;
    }

    /**
     * @return Builder<LoanInstallment>
     */
    private function unpaidOf(Wallet $wallet): Builder
    {
        return LoanInstallment::query()
            ->whereHas('loan', fn (Builder $query): Builder => $query->where('wallet_id', $wallet->id))
            ->where('status', '!=', InstallmentStatus::Paid);
    }

    /**
     * @param  Collection<int, LoanInstallment>  $unpaid
     */
    private function limitLeft(Collection $unpaid): int
    {
        return max(0, (int) config('loans.limit_cents') - $unpaid->sum('amortization_cents') + $unpaid->sum('paid_amortization_cents'));
    }

    /**
     * @throws LoanException
     */
    private function assertCanBorrow(Wallet $wallet, int $principalCents): void
    {
        $unpaid = $this->unpaidOf($wallet)->lockForUpdate()->get();

        if ($unpaid->contains('status', InstallmentStatus::Overdue)) {
            throw new LoanException('Você tem parcela em atraso. Pague ou renegocie antes de contratar outro empréstimo.');
        }

        $available = $this->limitLeft($unpaid);

        if ($principalCents > $available) {
            throw new LoanException('O valor passa do seu limite. Disponível agora: '.Money::label($available).'.');
        }
    }

    /**
     * @throws LoanException
     */
    private function assertPayable(LoanInstallment $installment): void
    {
        if ($installment->status === InstallmentStatus::Renegotiated) {
            throw new LoanException('Esta parcela está num acordo. Pague pela tela do acordo.');
        }

        if ($installment->status === InstallmentStatus::Paid) {
            throw new LoanException('Esta parcela já foi paga, pelo acordo.');
        }

        if (! $installment->isPayableOn($this->businessDate->today())) {
            throw new LoanException("Esta parcela só pode ser paga a partir de {$installment->due_date->format('d/m/Y')}.");
        }
    }

    private function register(Wallet $wallet, LoanQuote $quote, LedgerTransaction $transaction): Loan
    {
        $loan = Loan::query()->create([
            'wallet_id' => $wallet->id,
            'ledger_transaction_id' => $transaction->id,
            'system' => $quote->system,
            'principal_cents' => $quote->principalCents,
            'iof_daily_cents' => $quote->iofDailyCents,
            'iof_additional_cents' => $quote->iofAdditionalCents,
            'monthly_rate_ppm' => $quote->monthlyRatePpm,
            'effective_cost_ppm' => $quote->effectiveCostPpm,
            'late_fee_ppm' => config('loans.late_fee_ppm'),
            'late_interest_monthly_ppm' => config('loans.late_interest_monthly_ppm'),
            'contracted_on' => $this->businessDate->today(),
        ]);

        foreach ($quote->installments as $row) {
            $loan->installments()->create([
                'number' => $row['number'],
                'due_date' => $row['due_date'],
                'amortization_cents' => $row['amortization_cents'],
                'interest_cents' => $row['interest_cents'],
            ]);
        }

        return $loan;
    }
}

<?php

declare(strict_types=1);

namespace App\Livewire\Loans;

use App\Domain\Loans\InstallmentStatus;
use App\Domain\Loans\Rate;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Services\Bank\BusinessDate;
use App\Services\Loans\LoanService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Show extends Component
{
    use MovesMoney;

    #[Locked]
    public int $loanId = 0;

    #[Locked]
    public ?int $receiptId = null;

    #[Locked]
    public int $paidNumber = 0;

    public function mount(string|int $loan): void
    {
        $this->loanId = (int) $loan;
    }

    public function pay(int $number, LoanService $loanService): void
    {
        $installment = $this->loan()->installments()->where('number', $number)->firstOrFail();
        $this->limitActions("payment.{$number}");

        $transaction = $this->moveMoney("payment.{$number}", fn () => $loanService->pay($installment));

        [$this->receiptId, $this->paidNumber] = [$transaction->id, $number];
    }

    private function loan(): Loan
    {
        return Loan::query()->where('wallet_id', $this->account()->id)->with(['installments.loan', 'agreements'])->findOrFail($this->loanId);
    }

    /**
     * @return array<string, mixed>
     */
    private function payable(LoanInstallment $installment, CarbonImmutable $today): array
    {
        $debt = $installment->debt();
        $isLate = $installment->status === InstallmentStatus::Overdue;
        $lateDays = (int) $installment->due_date->diffInDays($today);
        $paid = $installment->paid_amortization_cents + $installment->paid_interest_cents + $installment->paid_charges_cents;

        return [
            'number' => $installment->number,
            'dueDate' => $installment->due_date->format('d/m/Y'),
            'isLate' => $isLate,
            'badge' => $isLate ? "Atrasada há {$lateDays} ".($lateDays === 1 ? 'dia' : 'dias') : 'Vencida, ainda sem encargos',
            'lines' => array_filter([
                'Amortização' => Money::label($installment->amortization_cents),
                'Juros' => Money::label($installment->interest_cents),
                'Multa' => $isLate ? Money::label($installment->late_fee_cents) : null,
                'Mora até hoje' => $isLate ? Money::label($debt->lateInterestOn($today)) : null,
                'Já pago' => $paid > 0 ? '− '.Money::label($paid) : null,
            ]),
            'total' => Money::label($debt->remainingOn($today)),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(Loan $loan): array
    {
        $balance = $loan->principal_cents;
        $rows = [];

        foreach ($loan->installments as $installment) {
            $balance -= $installment->amortization_cents;
            $rows[] = [
                'number' => $installment->number,
                'dueDate' => $installment->due_date->format('d/m/Y'),
                'amortization' => Money::digits($installment->amortization_cents),
                'interest' => Money::digits($installment->interest_cents),
                'total' => Money::digits($installment->totalCents()),
                'balance' => Money::digits($balance),
                'status' => $installment->status->label(),
                'tone' => match ($installment->status) {
                    InstallmentStatus::Open => 'info',
                    InstallmentStatus::Overdue => 'error',
                    InstallmentStatus::Paid => 'ok',
                    InstallmentStatus::Renegotiated => 'warn',
                },
                'receiptUrl' => is_null($installment->ledger_transaction_id) ? null : route('receipt.show', $installment->ledger_transaction_id),
                'paidOn' => $installment->paid_on?->format('d/m/Y'),
                'paidCharges' => $installment->status === InstallmentStatus::Paid && $installment->paid_charges_cents > 0 ? Money::label($installment->paid_charges_cents) : null,
            ];
        }

        return $rows;
    }

    public function render(BusinessDate $businessDate): View
    {
        $loan = $this->loan();
        $today = $businessDate->today();
        $installments = $loan->installments;
        $payable = $installments->filter(fn (LoanInstallment $installment): bool => $installment->isPayableOn($today));

        return view('livewire.loans.show', [
            'loan' => $loan,
            'principal' => Money::label($loan->principal_cents),
            'owed' => Money::label($installments->sum('amortization_cents') - $installments->sum('paid_amortization_cents')),
            'paidCount' => $installments->where('status', InstallmentStatus::Paid)->count(),
            'nextDue' => $installments->first(fn (LoanInstallment $installment): bool => $installment->status === InstallmentStatus::Open && ! $installment->isPayableOn($today))?->due_date->format('d/m/Y'),
            'isLate' => $payable->contains('status', InstallmentStatus::Overdue),
            'payable' => $payable->map(fn (LoanInstallment $installment): array => $this->payable($installment, $today))->values()->all(),
            'rows' => $this->rows($loan),
            'net' => Money::label($loan->principal_cents - $loan->iofCents()),
            'iof' => Money::label($loan->iofCents()),
            'monthlyRate' => Rate::percent($loan->monthly_rate_ppm),
            'annualRate' => Rate::percent(Rate::annual($loan->monthly_rate_ppm)),
            'effectiveCost' => Rate::percent($loan->effective_cost_ppm),
            'lateFee' => Rate::percent($loan->late_fee_ppm),
            'lateInterest' => Rate::percent($loan->late_interest_monthly_ppm),
        ]);
    }
}

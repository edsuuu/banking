<?php

declare(strict_types=1);

namespace App\Livewire\Debts;

use App\Domain\Debts\AgreementStatus;
use App\Domain\Loans\InstallmentStatus;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\DebtAgreement;
use App\Models\LoanInstallment;
use App\Models\Wallet;
use App\Services\Bank\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

final class Index extends Component
{
    use MovesMoney;
    use PresentsAgreements;

    /**
     * @return Collection<int, LoanInstallment>
     */
    private function overdue(Wallet $wallet): Collection
    {
        return LoanInstallment::query()->with('loan')
            ->whereHas('loan', fn (Builder $query): Builder => $query->where('wallet_id', $wallet->id))
            ->where('status', InstallmentStatus::Overdue)
            ->orderBy('loan_id')->orderBy('number')
            ->get();
    }

    /**
     * @param  Collection<int, LoanInstallment>  $installments
     * @return array<string, mixed>
     */
    private function debt(Collection $installments, CarbonImmutable $today): array
    {
        $loan = $installments->firstOrFail()->loan;

        return [
            'identifier' => $loan->identifier(),
            'loanUrl' => route('loans.show', $loan->id),
            'proposeUrl' => route('debts.propose', $loan->id),
            'total' => Money::label($installments->sum(fn (LoanInstallment $installment): int => $installment->debt()->remainingOn($today))),
            'rows' => array_values($installments->map(function (LoanInstallment $installment) use ($today): array {
                $paid = $installment->paid_amortization_cents + $installment->paid_interest_cents + $installment->paid_charges_cents;

                return [
                    'number' => $installment->number,
                    'dueDate' => $installment->due_date->format('d/m/Y'),
                    'lateDays' => (int) $installment->due_date->diffInDays($today),
                    'amount' => Money::digits($installment->totalCents()),
                    'fee' => Money::digits($installment->late_fee_cents),
                    'lateInterest' => Money::digits($installment->debt()->lateInterestOn($today)),
                    'paid' => $paid > 0 ? Money::label($paid) : null,
                    'total' => Money::digits($installment->debt()->remainingOn($today)),
                ];
            })->all()),
        ];
    }

    /**
     * Proposta que venceu ou caiu some da lista: ela não vale mais nada.
     *
     * @return list<array<string, mixed>>
     */
    private function agreements(Wallet $wallet, CarbonImmutable $today): array
    {
        $agreements = [];
        $found = DebtAgreement::query()->with(['loan', 'debts.loan', 'installments'])
            ->whereHas('loan', fn (Builder $query): Builder => $query->where('wallet_id', $wallet->id))
            ->where(fn (Builder $query): Builder => $query->where('status', '!=', AgreementStatus::Proposed)->orWhere('valid_until', '>=', $today))
            ->latest('id')->get();

        foreach ($found as $agreement) {
            $isProposal = $agreement->status === AgreementStatus::Proposed;

            if ($isProposal && ! $agreement->stillCoversTheDebt()) {
                continue;
            }

            $next = $agreement->installments->firstWhere('paid_on', null)?->due_date->format('d/m/Y');

            $agreements[] = [
                ...$this->presentStatus($agreement, $today),
                'url' => route('debts.show', $agreement->id),
                'identifier' => $agreement->identifier(),
                'total' => Money::label($agreement->quoteOn($today)->totalCents()),
                'terms' => $agreement->installment_count === 0 ? 'À vista' : "Entrada e {$agreement->installment_count} parcelas",
                'loan' => $agreement->loan->identifier(),
                'date' => match ($agreement->status) {
                    AgreementStatus::Proposed => "vale até {$agreement->valid_until->format('d/m/Y')}",
                    AgreementStatus::Active => "próxima em {$next}",
                    default => "encerrado em {$agreement->closed_on?->format('d/m/Y')}",
                },
            ];
        }

        return $agreements;
    }

    public function render(BusinessDate $businessDate): View
    {
        $wallet = $this->account();
        $today = $businessDate->today();
        $overdue = $this->overdue($wallet);

        return view('livewire.debts.index', [
            'total' => Money::label($overdue->sum(fn (LoanInstallment $installment): int => $installment->debt()->remainingOn($today))),
            'today' => $today->format('d/m/Y'),
            'debts' => array_values($overdue->groupBy('loan_id')->map(fn (Collection $installments): array => $this->debt($installments, $today))->all()),
            'agreements' => $this->agreements($wallet, $today),
        ]);
    }
}

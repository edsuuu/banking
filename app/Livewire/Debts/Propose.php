<?php

declare(strict_types=1);

namespace App\Livewire\Debts;

use App\Domain\Debts\AgreementQuote;
use App\Domain\Money;
use App\Exceptions\Debts\DebtException;
use App\Livewire\Concerns\MovesMoney;
use App\Models\Loan;
use App\Services\Debts\AgreementService;
use App\Services\Debts\AgreementSimulator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Propose extends Component
{
    use MovesMoney;
    use PresentsAgreements;

    private const int SUGGESTED_INSTALLMENTS = 6;

    #[Locked]
    public int $loanId = 0;

    public string $downPayment = '';

    public string $installments = '';

    #[Locked]
    public int $downPaymentCents = 0;

    #[Locked]
    public int $installmentCount = 0;

    public function mount(string|int $loan, AgreementSimulator $simulator): void
    {
        $this->loanId = (int) $loan;
        $loan = $this->loan();

        if ($simulator->overdueOf($loan)->isEmpty()) {
            $this->redirectRoute('debts.index');

            return;
        }

        $this->installmentCount = self::SUGGESTED_INSTALLMENTS;
        $this->downPaymentCents = $simulator->minimumDownPayment($loan);
        $this->installments = (string) $this->installmentCount;
        $this->downPayment = Money::digits($this->downPaymentCents);
    }

    public function calculate(): void
    {
        $this->reset('downPaymentCents', 'installmentCount');

        $cents = $this->cents('downPayment');
        [$fewest, $most] = [config('debts.minimum_installments'), config('debts.maximum_installments')];
        $this->validate(
            ['installments' => ['required', 'integer', "between:{$fewest},{$most}"]],
            ['installments.*' => "Informe um número de {$fewest} a {$most}."],
        );

        [$this->downPaymentCents, $this->installmentCount] = [$cents, (int) $this->installments];
    }

    public function proposeCash(AgreementSimulator $simulator, AgreementService $agreements): void
    {
        $this->propose('cash', $agreements, fn (Loan $loan): AgreementQuote => $simulator->cash($loan));
    }

    public function proposeInstallments(AgreementSimulator $simulator, AgreementService $agreements): void
    {
        $this->propose('downPayment', $agreements, fn (Loan $loan): AgreementQuote => $simulator->inInstallments($loan, $this->downPaymentCents, $this->installmentCount));
    }

    /**
     * @param  callable(Loan): AgreementQuote  $quote
     */
    private function propose(string $field, AgreementService $agreements, callable $quote): void
    {
        $loan = $this->loan();
        $this->limitActions($field);
        $agreement = $this->moveMoney($field, fn () => $agreements->propose($loan, $quote($loan)));

        $this->redirectRoute('debts.show', $agreement->id);
    }

    private function loan(): Loan
    {
        return Loan::query()->where('wallet_id', $this->account()->id)->findOrFail($this->loanId);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function inInstallments(Loan $loan, AgreementSimulator $simulator): ?array
    {
        if ($this->installmentCount === 0) {
            return null;
        }

        try {
            return $this->presentQuote($simulator->inInstallments($loan, $this->downPaymentCents, $this->installmentCount));
        } catch (DebtException $exception) {
            $this->addError('downPayment', $exception->getMessage());

            return null;
        }
    }

    public function render(AgreementSimulator $simulator): View
    {
        $loan = $this->loan();
        $overdue = $simulator->overdueOf($loan);
        $isOwed = $overdue->isNotEmpty();

        return view('livewire.debts.propose', [
            'loanUrl' => route('loans.show', $loan->id),
            'identifier' => $loan->identifier(),
            'numbers' => $overdue->pluck('number')->join(', ', ' e '),
            'count' => $overdue->count(),
            'cash' => $isOwed ? $this->presentQuote($simulator->cash($loan)) : null,
            'split' => $isOwed ? $this->inInstallments($loan, $simulator) : null,
            'minimum' => $isOwed ? Money::label($simulator->minimumDownPayment($loan)) : '',
            'installmentRange' => config('debts.minimum_installments').' a '.config('debts.maximum_installments'),
            'validDays' => config('debts.offer_valid_days'),
        ]);
    }
}

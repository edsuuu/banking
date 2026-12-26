<?php

declare(strict_types=1);

namespace App\Livewire\Loans;

use App\Domain\Loans\AmortizationSystem;
use App\Domain\Loans\LoanQuote;
use App\Domain\Loans\Rate;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Services\Bank\BusinessDate;
use App\Services\Loans\LoanService;
use App\Services\Loans\LoanSimulator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Contract extends Component
{
    use MovesMoney;
    use PresentsLoans;

    #[Locked]
    public string $system = '';

    #[Locked]
    public int $principalCents = 0;

    #[Locked]
    public int $installments = 0;

    #[Locked]
    public string $quotedOn = '';

    public function mount(Request $request, BusinessDate $businessDate): void
    {
        $query = Validator::make($request->query(), [
            'sistema' => ['required', Rule::enum(AmortizationSystem::class)],
            'valor' => ['required', 'integer', 'between:'.config('loans.minimum_cents').','.config('loans.limit_cents')],
            'parcelas' => ['required', 'integer', 'between:'.config('loans.minimum_installments').','.config('loans.maximum_installments')],
        ]);

        if ($query->fails()) {
            $this->redirectRoute('loans.index');

            return;
        }

        $this->system = $request->string('sistema')->value();
        $this->principalCents = $request->integer('valor');
        $this->installments = $request->integer('parcelas');
        $this->quotedOn = $businessDate->today()->toDateString();
    }

    public function confirm(LoanService $loanService, BusinessDate $businessDate): void
    {
        $wallet = $this->account();
        $this->limitActions('contract');
        $confirmation = $this->confirmation();

        if (is_null($confirmation)) {
            return;
        }

        $today = $businessDate->today()->toDateString();

        if ($this->quotedOn !== $today) {
            $this->quotedOn = $today;

            throw ValidationException::withMessages(['contract' => 'O dia virou enquanto você conferia, e os vencimentos mudaram. Confira de novo antes de contratar.']);
        }

        $loan = $this->moveMoney('contract', fn () => $loanService->contract(
            $wallet, AmortizationSystem::from($this->system), $this->principalCents, $this->installments, $this->operationKey, $confirmation,
        ));

        session()->flash('loan', 'Empréstimo contratado. '.Money::label($loan->principal_cents - $loan->iofCents()).' já estão no seu saldo.');
        $this->redirectRoute('loans.show', $loan->id);
    }

    /**
     * O demonstrativo que a Resolução CMN 4.881/2020 pede: cada parte em reais e em porcentagem do total financiado.
     *
     * @return list<array{string, string, string}>
     */
    private function statement(LoanQuote $quote): array
    {
        $lines = [
            'Valor que você recebe' => $quote->netCents(),
            'IOF diário' => $quote->iofDailyCents,
            'IOF adicional' => $quote->iofAdditionalCents,
            'Total financiado' => $quote->principalCents,
        ];
        $statement = [];

        foreach ($lines as $label => $cents) {
            $statement[] = [$label, Money::label($cents), Rate::percent(Rate::divide($cents * Rate::ONE, $quote->principalCents))];
        }

        return $statement;
    }

    public function render(LoanSimulator $simulator, LoanService $loanService): View
    {
        $quote = $simulator->simulate(AmortizationSystem::from($this->system), $this->principalCents, $this->installments);

        return view('livewire.loans.contract', [
            'quote' => $this->presentQuote($quote),
            'statement' => $this->statement($quote),
            'canContract' => $loanService->isForPerson($this->account()),
            'lateFee' => Rate::percent((int) config('loans.late_fee_ppm')),
            'lateInterest' => Rate::percent((int) config('loans.late_interest_monthly_ppm')),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Livewire\Loans;

use App\Domain\Loans\AmortizationSystem;
use App\Domain\Loans\InstallmentStatus;
use App\Domain\Loans\LoanQuote;
use App\Domain\Money;
use App\Exceptions\Loans\LoanException;
use App\Livewire\Concerns\MovesMoney;
use App\Models\Loan;
use App\Models\Wallet;
use App\Services\Loans\LoanService;
use App\Services\Loans\LoanSimulator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Index extends Component
{
    use MovesMoney;
    use PresentsLoans;

    public string $amount = '';

    public string $installments = '12';

    public string $system = AmortizationSystem::Price->value;

    #[Locked]
    public int $simulatedCents = 0;

    #[Locked]
    public int $simulatedInstallments = 0;

    public function simulate(LoanSimulator $simulator): void
    {
        $this->reset('simulatedCents', 'simulatedInstallments');

        $cents = $this->cents('amount');
        [$fewest, $most] = [config('loans.minimum_installments'), config('loans.maximum_installments')];
        $this->validate(
            ['installments' => ['required', 'integer', "between:{$fewest},{$most}"]],
            ['installments.*' => "Informe um número de {$fewest} a {$most}."],
        );

        try {
            $simulator->simulate(AmortizationSystem::Price, $cents, (int) $this->installments);
        } catch (LoanException $exception) {
            Log::channel('banking')->info('[INFO] simulação de empréstimo recusada', ['user_id' => Auth::id(), 'message' => $exception->getMessage()]);

            throw ValidationException::withMessages(['amount' => $exception->getMessage()]);
        }

        [$this->simulatedCents, $this->simulatedInstallments] = [$cents, (int) $this->installments];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function quotes(LoanSimulator $simulator): array
    {
        if ($this->simulatedCents === 0) {
            return [];
        }

        $quotes = array_map(
            fn (AmortizationSystem $system): LoanQuote => $simulator->simulate($system, $this->simulatedCents, $this->simulatedInstallments),
            AmortizationSystem::cases(),
        );
        $highest = max(array_map(fn (LoanQuote $quote): int => $quote->installments[0]['amortization_cents'] + $quote->installments[0]['interest_cents'], $quotes));

        return array_map(fn (LoanQuote $quote): array => [
            ...$this->presentQuote($quote),
            'url' => route('loans.contract', ['sistema' => $quote->system->value, 'valor' => $this->simulatedCents, 'parcelas' => $this->simulatedInstallments]),
            'bars' => array_map(function (array $row) use ($highest): array {
                $amortization = intdiv($row['amortization_cents'] * 100, $highest);

                return ['amortization' => $amortization, 'interest' => intdiv(($row['amortization_cents'] + $row['interest_cents']) * 100, $highest) - $amortization];
            }, $quote->installments),
        ], $quotes);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loans(Wallet $wallet): array
    {
        $loans = [];

        foreach (Loan::query()->with('installments')->where('wallet_id', $wallet->id)->latest('id')->get() as $loan) {
            $unpaid = $loan->installments->where('status', '!=', InstallmentStatus::Paid);
            $isLate = $unpaid->contains('status', InstallmentStatus::Overdue);
            $isRenegotiated = $unpaid->contains('status', InstallmentStatus::Renegotiated);

            $loans[] = [
                'url' => route('loans.show', $loan->id),
                'identifier' => $loan->identifier(),
                'principal' => Money::label($loan->principal_cents),
                'system' => $loan->system->label(),
                'progress' => ($loan->installments->count() - $unpaid->count())." de {$loan->installments->count()}",
                'nextDue' => $unpaid->firstWhere('status', InstallmentStatus::Open)?->due_date->format('d/m/Y'),
                'tone' => match (true) {
                    ! is_null($loan->settled_on) => 'ok',
                    $isLate => 'error',
                    $isRenegotiated => 'warn',
                    default => 'info',
                },
                'status' => match (true) {
                    ! is_null($loan->settled_on) => 'Quitado',
                    $isLate => 'Em atraso',
                    $isRenegotiated => 'Em acordo',
                    default => 'Em dia',
                },
            ];
        }

        return $loans;
    }

    public function render(LoanSimulator $simulator, LoanService $loanService): View
    {
        $wallet = $this->account();
        $quotes = $this->quotes($simulator);

        return view('livewire.loans.index', [
            'limit' => Money::label($loanService->availableLimit($wallet)),
            'canContract' => $loanService->isForPerson($wallet),
            'loans' => $this->loans($wallet),
            'minimum' => Money::label((int) config('loans.minimum_cents')),
            'maximum' => Money::label((int) config('loans.limit_cents')),
            'installmentRange' => config('loans.minimum_installments').' a '.config('loans.maximum_installments'),
            'quotes' => $quotes,
            'shown' => collect($quotes)->firstWhere('system', $this->system) ?? $quotes[0] ?? null,
        ]);
    }
}

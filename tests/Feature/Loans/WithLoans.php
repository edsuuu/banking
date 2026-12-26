<?php

declare(strict_types=1);

namespace Tests\Feature\Loans;

use App\Domain\Ledger\Posting;
use App\Domain\Loans\AmortizationSystem;
use App\Models\LedgerTransaction;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\User;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\RecentConfirmation;
use App\Services\Ledger\LedgerService;
use App\Services\Loans\LoanService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\WithHolders;
use Tests\Concerns\WithLedgerAccounts;

trait WithLoans
{
    use WithHolders;
    use WithLedgerAccounts;

    protected function startOn(string $date): void
    {
        $this->travelTo("{$date} 09:00:00");
        DB::table('bank_settings')->update(['last_run_date' => $date, 'day_offset' => 0]);
    }

    protected function advance(int $days): void
    {
        app(BusinessDate::class)->advance($days);
        $this->artisan('bank:run-day')->assertExitCode(0);
    }

    protected function borrow(User $user, int $cents = 1000000, int $installments = 12, AmortizationSystem $system = AmortizationSystem::Price, ?string $key = null): Loan
    {
        return app(LoanService::class)->contract($this->walletOf($user), $system, $cents, $installments, $key ?? (string) Str::uuid(), $this->confirmation());
    }

    protected function confirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? $this->fail('A confirmação de agora deveria valer.');
    }

    protected function installment(Loan $loan, int $number): LoanInstallment
    {
        return LoanInstallment::query()->where('loan_id', $loan->id)->where('number', $number)->sole();
    }

    /**
     * Zera o saldo do cliente, para o débito automático não achar dinheiro.
     */
    protected function emptyAccount(User $user): void
    {
        $this->move($user, 'settlement', $this->cents($user));
    }

    protected function deposit(User $user, int $cents): void
    {
        $code = "customer:{$this->walletOf($user)->id}";
        app(LedgerService::class)->post((string) Str::uuid(), 'deposit', (new Posting)->debit('settlement', $cents, 'Depósito')->credit($code, $cents, 'Depósito'));
    }

    private function move(User $user, string $destination, int $cents): void
    {
        if ($cents === 0) {
            return;
        }

        $code = "customer:{$this->walletOf($user)->id}";
        app(LedgerService::class)->post((string) Str::uuid(), 'withdrawal', (new Posting)->debit($code, $cents, 'Saída')->credit($destination, $cents, 'Saída'));
    }

    /**
     * @return array<string, int>
     */
    protected function legsOf(LedgerTransaction $transaction): array
    {
        return $transaction->entries()->with('account')->get()->mapWithKeys(fn ($entry): array => [$entry->account->code => $entry->amount_cents])->sortKeys()->all();
    }
}

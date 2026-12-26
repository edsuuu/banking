<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Domain\Loans\AmortizationSystem;
use App\Models\LedgerTransaction;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\User;
use App\Services\Loans\LoanService;
use Illuminate\Support\Facades\DB;
use Tests\Corrida\Scenarios\Loans\ContractLoan;
use Tests\Corrida\Scenarios\Loans\PayInstallment;
use Tests\Feature\Loans\WithLoans;

final class LoansTest extends RaceTestCase
{
    use WithLoans;

    private const int PROCESSES = 20;

    private User $marina;

    protected function setUp(): void
    {
        parent::setUp();

        $this->marina = $this->holderWithAccount();
    }

    public function test_the_same_installment_is_paid_once_by_twenty_processes(): void
    {
        $loan = $this->borrowDueToday(12);

        $results = $this->race(PayInstallment::class, self::PROCESSES, ['installment_ids' => [$this->installment($loan, 1)->id]]);

        $this->assertSame(['paga' => self::PROCESSES], $this->outcomes($results));
        $this->assertCount(1, array_unique(array_column($results, 'transaction_id')));
        $this->assertSame(979157 - 99863, $this->cents($this->marina));
        $this->assertLedgerCloses();
    }

    /**
     * Cada processo paga uma das duas últimas parcelas: um dos dois precisa enxergar a outra paga e encerrar o contrato.
     */
    public function test_the_last_two_installments_paid_together_close_the_loan(): void
    {
        $this->deposit($this->marina, 100000);
        $loan = $this->borrowDueToday(2);

        $this->race(PayInstallment::class, self::PROCESSES, ['installment_ids' => LoanInstallment::query()->where('loan_id', $loan->id)->pluck('id')->all()]);

        $this->assertNotNull($loan->refresh()->settled_on);
        $this->assertSame(0, $this->balance('loans_receivable'));
        $this->assertSame(2, LedgerTransaction::query()->where('kind', 'loan_installment')->count());
        $this->assertLedgerCloses();
    }

    public function test_the_same_contract_sent_by_twenty_processes_releases_once(): void
    {
        $outcomes = $this->outcomes($this->race(ContractLoan::class, self::PROCESSES, [
            'wallet_id' => $this->walletOf($this->marina)->id, 'cents' => 1000000, 'keys' => ['mesma-chave'],
        ]));

        $this->assertSame([self::PROCESSES], array_values($outcomes));
        $this->assertSame([1, 12, -1000000], [Loan::query()->count(), LoanInstallment::query()->count(), $this->balance('loans_receivable')]);
        $this->assertLedgerCloses();
    }

    public function test_contracts_sent_together_do_not_pass_the_limit(): void
    {
        $outcomes = $this->outcomes($this->race(ContractLoan::class, self::PROCESSES, [
            'wallet_id' => $this->walletOf($this->marina)->id,
            'cents' => 700000,
            'keys' => array_map(fn (int $index): string => "pedido-{$index}", range(1, self::PROCESSES)),
        ]));

        $this->assertSame(self::PROCESSES - 2, $outcomes['recusado']);
        $this->assertSame([2, -1400000], [Loan::query()->count(), $this->balance('loans_receivable')]);
        $this->assertLedgerCloses();
    }

    /**
     * Os processos da corrida usam o relógio real, então quem muda de data é a parcela.
     */
    private function borrowDueToday(int $installments): Loan
    {
        $this->travelTo('2026-12-23 09:00:00');
        $loan = app(LoanService::class)->contract($this->walletOf($this->marina), AmortizationSystem::Price, 1000000, $installments, 'contrato', $this->confirmation());
        $this->travelBack();
        DB::table('loan_installments')->update(['due_date' => today()]);

        return $loan;
    }
}

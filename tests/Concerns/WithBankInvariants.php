<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Consortium\BidStatus;
use App\Domain\Debts\AgreementStatus;
use App\Domain\Loans\InstallmentStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * O que o bank:audit não enxerga: o livro pode fechar em zero com o registro de um lado faltando do outro.
 */
trait WithBankInvariants
{
    protected function assertBankInvariants(): void
    {
        $this->artisan('bank:audit')->assertExitCode(0);

        $this->assertOneRecordPerTransaction('withdrawal_hold', DB::table('withdrawal_requests'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('pix', DB::table('pix_payments'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('pix_refund', DB::table('pix_refunds'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('loan_disbursement', DB::table('loans'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('loan_installment', DB::table('loan_installments'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('agreement_installment', DB::table('debt_agreement_installments'), 'ledger_transaction_id');
        $this->assertOneRecordPerTransaction('consortium_bid', DB::table('consortium_bids'), 'hold_transaction_id');
        $this->assertOneRecordPerTransaction('consortium_installment', DB::table('consortium_installments')->whereNull('consortium_bid_id'), 'ledger_transaction_id');

        $this->assertHeldMatchesWhatIsWaiting();
        $this->assertRefundsMatch();
        $this->assertReceivablesMatch();

        foreach (DB::table('consortium_groups')->whereNotNull('closed_on')->pluck('id') as $groupId) {
            $this->assertSame(0, $this->balanceOfAccount("consortium_fund:{$groupId}"), "o fundo comum do grupo encerrado {$groupId} sobrou");
        }
    }

    private function assertOneRecordPerTransaction(string $kind, Builder $records, string $column): void
    {
        $posted = DB::table('ledger_transactions')->where('kind', $kind)->orderBy('id')->pluck('id')->map(intval(...))->all();
        $recorded = $records->whereNotNull($column)->orderBy($column)->pluck($column)->map(intval(...))->all();

        $this->assertSame($posted, $recorded, "lançamentos '{$kind}' e registros não batem um a um");
    }

    private function assertHeldMatchesWhatIsWaiting(): void
    {
        foreach (DB::table('wallets')->whereNotNull('opened_at')->pluck('id') as $walletId) {
            $waiting = DB::table('withdrawal_requests')->where('wallet_id', $walletId)->where('status', 'pending')->sum('amount_cents')
                + DB::table('wallet_holds')->where('wallet_id', $walletId)->where('status', 'active')->sum('amount_cents')
                + DB::table('consortium_bids')->join('consortium_quotas', 'consortium_quotas.id', '=', 'consortium_bids.consortium_quota_id')
                    ->where('consortium_quotas.wallet_id', $walletId)->where('consortium_bids.status', BidStatus::Held->value)->sum('consortium_bids.amount_cents');

            $this->assertSame((int) $waiting, $this->balanceOfAccount("held:{$walletId}"), "o retido da conta {$walletId} não é o que está esperando");
        }
    }

    private function assertRefundsMatch(): void
    {
        foreach (DB::table('pix_payments')->get() as $payment) {
            $refunded = (int) DB::table('pix_refunds')->where('pix_payment_id', $payment->id)->sum('amount_cents');

            $this->assertSame($refunded, (int) $payment->refunded_cents, "Pix {$payment->id}: a soma das devoluções não é a guardada");
            $this->assertLessThanOrEqual((int) $payment->amount_cents, $refunded, "Pix {$payment->id}: devolveu mais do que recebeu");
        }
    }

    private function assertReceivablesMatch(): void
    {
        $loans = DB::table('loan_installments')->whereIn('status', [InstallmentStatus::Open->value, InstallmentStatus::Overdue->value])
            ->sum(DB::raw('amortization_cents - paid_amortization_cents'));
        $agreements = DB::table('debt_agreement_installments')->join('debt_agreements', 'debt_agreements.id', '=', 'debt_agreement_installments.debt_agreement_id')
            ->where('debt_agreements.status', AgreementStatus::Active->value)->whereNull('debt_agreement_installments.paid_on')->sum('principal_cents');

        $this->assertSame((int) $loans, -$this->balanceOfAccount('loans_receivable'), 'o a receber de empréstimo não é o que falta nas parcelas');
        $this->assertSame((int) $agreements, -$this->balanceOfAccount('agreements_receivable'), 'o a receber de acordo não é o que falta nas parcelas');
    }

    private function balanceOfAccount(string $code): int
    {
        return (int) DB::table('ledger_accounts')->where('code', $code)->value('balance_cents');
    }
}

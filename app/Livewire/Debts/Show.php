<?php

declare(strict_types=1);

namespace App\Livewire\Debts;

use App\Domain\Debts\AgreementStatus;
use App\Domain\Loans\InstallmentStatus;
use App\Domain\Loans\Rate;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\DebtAgreement;
use App\Models\DebtAgreementInstallment;
use App\Models\LedgerTransaction;
use App\Models\LoanInstallment;
use App\Services\Bank\BusinessDate;
use App\Services\Debts\AgreementService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Show extends Component
{
    use MovesMoney;
    use PresentsAgreements;

    #[Locked]
    public int $agreementId = 0;

    #[Locked]
    public ?int $receiptId = null;

    #[Locked]
    public string $done = '';

    public function mount(string|int $agreement): void
    {
        $this->agreementId = (int) $agreement;
    }

    public function accept(AgreementService $agreements): void
    {
        $agreement = $this->agreement();
        $this->limitActions('accept');
        $this->moveMoney('accept', fn () => $agreements->accept($agreement));

        $this->receiptId = LedgerTransaction::query()->where('idempotency_key', "agreement:{$agreement->id}:down-payment")->value('id');
        $this->done = 'Acordo aceito. '.Money::label($agreement->down_payment_cents).' saíram do seu saldo.';
    }

    public function pay(int $number, AgreementService $agreements): void
    {
        $installment = $this->agreement()->installments()->where('number', $number)->firstOrFail();
        $this->limitActions('payment');

        $this->receiptId = $this->moveMoney('payment', fn () => $agreements->pay($installment))->id;
        $this->done = "Parcela {$number} do acordo paga.";
    }

    private function agreement(): DebtAgreement
    {
        return DebtAgreement::query()->with(['loan', 'debts.loan', 'installments', 'acceptance'])
            ->whereHas('loan', fn (Builder $query): Builder => $query->where('wallet_id', $this->account()->id))
            ->findOrFail($this->agreementId);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function payable(DebtAgreement $agreement, CarbonImmutable $today): ?array
    {
        $installment = $agreement->installments->firstWhere('paid_on', null);

        if ($agreement->status !== AgreementStatus::Active || is_null($installment) || $installment->due_date->greaterThan($today)) {
            return null;
        }

        return [
            'number' => $installment->number,
            'dueDate' => $installment->due_date->format('d/m/Y'),
            'principal' => Money::label($installment->principal_cents),
            'interest' => Money::label($installment->interest_cents),
            'total' => Money::label($installment->totalCents()),
            'graceUntil' => $agreement->graceUntil($installment->due_date)->format('d/m/Y'),
        ];
    }

    /**
     * Antes do aceite as parcelas vêm da conta da proposta; depois, do que foi gravado.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(DebtAgreement $agreement, CarbonImmutable $today): array
    {
        $rows = [];

        if ($agreement->status === AgreementStatus::Proposed) {
            foreach ($agreement->quoteOn($today)->installments as $row) {
                $rows[] = $this->row($row['number'], $row['due_date'], $row['principal_cents'], $row['interest_cents']);
            }
        }

        foreach ($agreement->installments as $installment) {
            $rows[] = [
                ...$this->row($installment->number, $installment->due_date, $installment->principal_cents, $installment->interest_cents),
                ...$this->installmentStatus($agreement, $installment, $today),
                'receiptUrl' => is_null($installment->ledger_transaction_id) ? null : route('receipt.show', $installment->ledger_transaction_id),
                'paidOn' => $installment->paid_on?->format('d/m/Y'),
                'paidCharges' => null,
            ];
        }

        $balance = $agreement->quoteOn($today)->totalCents() - $agreement->down_payment_cents;

        foreach ($rows as $index => $row) {
            $balance -= $row['principalCents'];
            $rows[$index]['balance'] = Money::digits($balance);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $number, CarbonImmutable $dueDate, int $principalCents, int $interestCents): array
    {
        return [
            'number' => $number,
            'dueDate' => $dueDate->format('d/m/Y'),
            'principalCents' => $principalCents,
            'amortization' => Money::digits($principalCents),
            'interest' => Money::digits($interestCents),
            'total' => Money::digits($principalCents + $interestCents),
        ];
    }

    /**
     * @return array{status: string, tone: string}
     */
    private function installmentStatus(DebtAgreement $agreement, DebtAgreementInstallment $installment, CarbonImmutable $today): array
    {
        return match (true) {
            ! is_null($installment->paid_on) => ['status' => 'Paga', 'tone' => 'ok'],
            $agreement->status === AgreementStatus::Broken => ['status' => 'Sem efeito', 'tone' => 'info'],
            $installment->due_date->lessThan($today) => ['status' => 'Vencida', 'tone' => 'warn'],
            default => ['status' => 'A vencer', 'tone' => 'info'],
        };
    }

    /**
     * A situação de hoje das parcelas originais, com tudo o que já entrou nelas.
     *
     * @return list<array<string, mixed>>
     */
    private function debts(DebtAgreement $agreement, CarbonImmutable $today): array
    {
        return array_values($agreement->debts->map(fn (LoanInstallment $installment): array => [
            'number' => $installment->number,
            'dueDate' => $installment->due_date->format('d/m/Y'),
            'status' => $installment->status->label(),
            'tone' => match ($installment->status) {
                InstallmentStatus::Overdue => 'error',
                InstallmentStatus::Renegotiated => 'warn',
                default => 'ok',
            },
            'charges' => Money::digits($installment->paid_charges_cents),
            'interest' => Money::digits($installment->paid_interest_cents),
            'amortization' => Money::digits($installment->paid_amortization_cents),
            'left' => match ($installment->status) {
                InstallmentStatus::Overdue => Money::digits($installment->debt()->remainingOn($today)),
                InstallmentStatus::Renegotiated => 'em acordo',
                default => Money::digits(0),
            },
        ])->all());
    }

    /**
     * Por que a proposta não pode mais ser aceita. Nulo quando ela vale.
     */
    private function whyItFell(DebtAgreement $agreement, CarbonImmutable $today): ?string
    {
        return match (true) {
            $agreement->status !== AgreementStatus::Proposed => null,
            $today->greaterThan($agreement->valid_until) => "Esta proposta valeu até {$agreement->valid_until->format('d/m/Y')}.",
            ! $agreement->stillCoversTheDebt() => 'Esta proposta caiu: uma das parcelas dela foi paga ou entrou em outro acordo.',
            default => null,
        };
    }

    public function render(BusinessDate $businessDate): View
    {
        $agreement = $this->agreement();
        $acceptance = $agreement->acceptance;
        $today = $businessDate->today();
        $quote = $agreement->quoteOn($today);
        $first = $quote->installments[0]['due_date'] ?? null;
        $unpaid = $agreement->installments->whereNull('paid_on');

        return view('livewire.debts.show', [
            ...$this->presentStatus($agreement, $today),
            'agreement' => $agreement,
            'quote' => $this->presentQuote($quote),
            'loanUrl' => route('loans.show', $agreement->loan_id),
            'loanIdentifier' => $agreement->loan->identifier(),
            'covered' => ($agreement->debts->count() === 1 ? 'parcela ' : 'parcelas ').$agreement->debts->pluck('number')->join(', ', ' e '),
            'whyItFell' => $this->whyItFell($agreement, $today),
            'acceptedAt' => is_null($acceptance) ? null : $acceptance->business_date->setTimeFrom($acceptance->created_at)->format('d/m/Y \à\s H:i'),
            'breaksOn' => is_null($first) ? null : $agreement->graceUntil($first)->addDay()->format('d/m/Y'),
            'lateInterest' => Rate::percent($agreement->loan->late_interest_monthly_ppm),
            'payable' => $this->payable($agreement, $today),
            'rows' => $this->rows($agreement, $today),
            'debts' => $agreement->status === AgreementStatus::Broken ? $this->debts($agreement, $today) : [],
            'paid' => Money::label(array_sum(array_column($agreement->payments(), 'cents'))),
            'paidCount' => $agreement->installments->count() - $unpaid->count(),
            'owed' => Money::label($unpaid->sum('principal_cents')),
            'nextDue' => $unpaid->first()?->due_date->format('d/m/Y'),
        ]);
    }
}

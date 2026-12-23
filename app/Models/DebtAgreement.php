<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Debts\AgreementQuote;
use App\Domain\Debts\AgreementStatus;
use App\Domain\Loans\BankCalendar;
use App\Domain\Loans\InstallmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $loan_id
 * @property int|null $ledger_transaction_id
 * @property AgreementStatus $status
 * @property int $amortization_cents
 * @property int $interest_cents
 * @property int $charges_cents
 * @property int $discount_cents
 * @property int $down_payment_cents
 * @property int $installment_count
 * @property int $monthly_rate_ppm
 * @property int|null $effective_cost_ppm
 * @property int $tolerance_days
 * @property CarbonImmutable $proposed_on
 * @property CarbonImmutable $valid_until
 * @property CarbonImmutable|null $closed_on
 * @property string|null $break_reason
 * @property Loan $loan
 * @property LedgerTransaction|null $acceptance
 * @property Collection<int, LoanInstallment> $debts
 * @property Collection<int, DebtAgreementInstallment> $installments
 */
final class DebtAgreement extends Model
{
    protected $fillable = [
        'loan_id',
        'ledger_transaction_id',
        'status',
        'amortization_cents',
        'interest_cents',
        'charges_cents',
        'discount_cents',
        'down_payment_cents',
        'installment_count',
        'monthly_rate_ppm',
        'effective_cost_ppm',
        'tolerance_days',
        'proposed_on',
        'valid_until',
        'closed_on',
        'break_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AgreementStatus::class,
            'amortization_cents' => 'integer',
            'interest_cents' => 'integer',
            'charges_cents' => 'integer',
            'discount_cents' => 'integer',
            'down_payment_cents' => 'integer',
            'installment_count' => 'integer',
            'monthly_rate_ppm' => 'integer',
            'effective_cost_ppm' => 'integer',
            'tolerance_days' => 'integer',
            'proposed_on' => 'immutable_date:Y-m-d',
            'valid_until' => 'immutable_date:Y-m-d',
            'closed_on' => 'immutable_date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function acceptance(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id');
    }

    /**
     * As parcelas do empréstimo que o acordo cobre, da mais antiga para a mais nova.
     *
     * @return BelongsToMany<LoanInstallment, $this>
     */
    public function debts(): BelongsToMany
    {
        return $this->belongsToMany(LoanInstallment::class)->orderBy('number');
    }

    /**
     * @return HasMany<DebtAgreementInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(DebtAgreementInstallment::class)->orderBy('number');
    }

    public function identifier(): string
    {
        return 'ACO-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * A mora que correu depois da proposta entra igual nos encargos e no desconto: o total prometido não muda.
     */
    public function quoteOn(CarbonImmutable $date): AgreementQuote
    {
        $increase = $this->status === AgreementStatus::Proposed
            ? max(0, $this->debts->sum(fn (LoanInstallment $installment): int => $installment->debt()->chargesOn($date)) - $this->charges_cents)
            : 0;

        return new AgreementQuote(
            $this->amortization_cents,
            $this->interest_cents,
            $this->charges_cents + $increase,
            $this->discount_cents + $increase,
            $this->down_payment_cents,
            $this->installment_count,
            $this->monthly_rate_ppm,
            $this->proposed_on,
        );
    }

    /**
     * Falso quando uma das parcelas foi paga ou entrou em outro acordo depois da proposta.
     */
    public function stillCoversTheDebt(): bool
    {
        $owed = $this->debts->sum(fn (LoanInstallment $installment): int => $installment->debt()->amortization() + $installment->debt()->interest());

        return $owed === $this->amortization_cents + $this->interest_cents
            && $this->debts->every(fn (LoanInstallment $installment): bool => $installment->status === InstallmentStatus::Overdue);
    }

    /**
     * Último dia para pagar uma parcela sem quebrar o acordo. Se cair em dia sem banco, vai para o próximo dia útil.
     */
    public function graceUntil(CarbonImmutable $dueDate): CarbonImmutable
    {
        return CarbonImmutable::instance((new BankCalendar(config('loans.holidays')))->onOrAfter($dueDate->addDays($this->tolerance_days)));
    }

    /**
     * @return list<array{date: CarbonImmutable, cents: int}>
     */
    public function payments(): array
    {
        if (is_null($this->acceptance)) {
            return [];
        }

        $payments = [['date' => $this->acceptance->business_date->toImmutable(), 'cents' => $this->down_payment_cents]];

        foreach ($this->installments as $installment) {
            if (! is_null($installment->paid_on)) {
                $payments[] = ['date' => $installment->paid_on, 'cents' => $installment->totalCents()];
            }
        }

        return $payments;
    }
}

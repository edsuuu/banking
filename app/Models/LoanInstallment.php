<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Loans\InstallmentDebt;
use App\Domain\Loans\InstallmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $loan_id
 * @property int|null $ledger_transaction_id
 * @property int $number
 * @property CarbonImmutable $due_date
 * @property InstallmentStatus $status
 * @property int $amortization_cents
 * @property int $interest_cents
 * @property int $late_fee_cents
 * @property int $late_interest_cents
 * @property CarbonImmutable|null $late_since
 * @property int $paid_amortization_cents
 * @property int $paid_interest_cents
 * @property int $paid_charges_cents
 * @property CarbonImmutable|null $paid_on
 * @property Loan $loan
 * @property LedgerTransaction|null $payment
 */
final class LoanInstallment extends Model
{
    protected $fillable = [
        'loan_id',
        'number',
        'due_date',
        'amortization_cents',
        'interest_cents',
    ];

    protected $attributes = [
        'status' => InstallmentStatus::Open->value,
        'late_fee_cents' => 0,
        'late_interest_cents' => 0,
        'paid_amortization_cents' => 0,
        'paid_interest_cents' => 0,
        'paid_charges_cents' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'immutable_date:Y-m-d',
            'status' => InstallmentStatus::class,
            'amortization_cents' => 'integer',
            'interest_cents' => 'integer',
            'late_fee_cents' => 'integer',
            'late_interest_cents' => 'integer',
            'late_since' => 'immutable_date:Y-m-d',
            'paid_amortization_cents' => 'integer',
            'paid_interest_cents' => 'integer',
            'paid_charges_cents' => 'integer',
            'paid_on' => 'immutable_date:Y-m-d',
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
    public function payment(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id');
    }

    public function totalCents(): int
    {
        return $this->amortization_cents + $this->interest_cents;
    }

    public function debt(): InstallmentDebt
    {
        return new InstallmentDebt(
            $this->amortization_cents,
            $this->interest_cents,
            $this->loan->late_interest_monthly_ppm,
            $this->late_fee_cents,
            $this->late_interest_cents,
            $this->late_since,
            $this->paid_amortization_cents,
            $this->paid_interest_cents,
            $this->paid_charges_cents,
        );
    }

    /**
     * O que muda na parcela quando a dívida dela recebe um pagamento.
     *
     * @return array<string, mixed>
     */
    public static function columnsOf(InstallmentDebt $debt): array
    {
        return [
            'late_interest_cents' => $debt->lateInterestCents,
            'late_since' => $debt->lateSince,
            'paid_amortization_cents' => $debt->paidAmortizationCents,
            'paid_interest_cents' => $debt->paidInterestCents,
            'paid_charges_cents' => $debt->paidChargesCents,
        ];
    }

    public function isPayableOn(CarbonImmutable $date): bool
    {
        return $this->status === InstallmentStatus::Overdue
            || ($this->status === InstallmentStatus::Open && $this->due_date->lessThanOrEqualTo($date));
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $debt_agreement_id
 * @property int|null $ledger_transaction_id
 * @property int $number
 * @property CarbonImmutable $due_date
 * @property int $principal_cents
 * @property int $interest_cents
 * @property CarbonImmutable|null $paid_on
 * @property DebtAgreement $agreement
 * @property LedgerTransaction|null $payment
 */
final class DebtAgreementInstallment extends Model
{
    protected $fillable = [
        'debt_agreement_id',
        'ledger_transaction_id',
        'number',
        'due_date',
        'principal_cents',
        'interest_cents',
        'paid_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'immutable_date:Y-m-d',
            'principal_cents' => 'integer',
            'interest_cents' => 'integer',
            'paid_on' => 'immutable_date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<DebtAgreement, $this>
     */
    public function agreement(): BelongsTo
    {
        return $this->belongsTo(DebtAgreement::class, 'debt_agreement_id');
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
        return $this->principal_cents + $this->interest_cents;
    }
}

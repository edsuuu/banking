<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $consortium_quota_id
 * @property int $number
 * @property CarbonImmutable $due_date
 * @property int $fund_cents
 * @property int $reserve_cents
 * @property int $fee_cents
 * @property int|null $ledger_transaction_id
 * @property int|null $consortium_bid_id
 * @property CarbonImmutable|null $paid_on
 * @property ConsortiumQuota $quota
 * @property LedgerTransaction|null $payment
 */
final class ConsortiumInstallment extends Model
{
    protected $fillable = [
        'number',
        'due_date',
        'fund_cents',
        'reserve_cents',
        'fee_cents',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'due_date' => 'immutable_date:Y-m-d',
            'fund_cents' => 'integer',
            'reserve_cents' => 'integer',
            'fee_cents' => 'integer',
            'paid_on' => 'immutable_date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<ConsortiumQuota, $this>
     */
    public function quota(): BelongsTo
    {
        return $this->belongsTo(ConsortiumQuota::class, 'consortium_quota_id');
    }

    /**
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id');
    }

    /**
     * @return array{fund_cents: int, reserve_cents: int, fee_cents: int}
     */
    public function parts(): array
    {
        return ['fund_cents' => $this->fund_cents, 'reserve_cents' => $this->reserve_cents, 'fee_cents' => $this->fee_cents];
    }

    public function totalCents(): int
    {
        return array_sum($this->parts());
    }

    public function isPaid(): bool
    {
        return ! is_null($this->ledger_transaction_id);
    }

    public function isOverdueOn(CarbonImmutable $date): bool
    {
        return ! $this->isPaid() && $this->due_date->lessThan($date);
    }
}

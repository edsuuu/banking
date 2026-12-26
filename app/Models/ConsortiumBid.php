<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Consortium\BidStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $consortium_quota_id
 * @property int $hold_transaction_id
 * @property int $assembly_number
 * @property int $installment_count
 * @property int $amount_cents
 * @property BidStatus $status
 * @property ConsortiumQuota $quota
 */
final class ConsortiumBid extends Model
{
    protected $fillable = [
        'consortium_quota_id',
        'hold_transaction_id',
        'assembly_number',
        'installment_count',
        'amount_cents',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assembly_number' => 'integer',
            'installment_count' => 'integer',
            'amount_cents' => 'integer',
            'status' => BidStatus::class,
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
    public function hold(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'hold_transaction_id');
    }
}

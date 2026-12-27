<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Cards\DeclineReason;
use App\Domain\Cards\InstallmentPlan;
use App\Domain\Cards\PurchaseStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $card_id
 * @property string $request_key
 * @property string $merchant_name
 * @property int $amount_cents
 * @property int $installments
 * @property PurchaseStatus $status
 * @property DeclineReason|null $decline_reason
 * @property int $returned_cents
 * @property Carbon $authorized_on
 * @property Carbon|null $captured_on
 * @property int|null $capture_transaction_id
 * @property Card $card
 * @property CardDispute|null $dispute
 */
final class CardPurchase extends Model
{
    protected $fillable = [
        'card_id',
        'request_key',
        'merchant_name',
        'amount_cents',
        'installments',
        'status',
        'decline_reason',
        'authorized_on',
    ];

    protected $attributes = ['returned_cents' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'installments' => 'integer',
            'status' => PurchaseStatus::class,
            'decline_reason' => DeclineReason::class,
            'returned_cents' => 'integer',
            'authorized_on' => 'immutable_date:Y-m-d',
            'captured_on' => 'immutable_date:Y-m-d',
        ];
    }

    public function plan(): InstallmentPlan
    {
        return new InstallmentPlan($this->amount_cents, $this->installments);
    }

    public function refundableCents(): int
    {
        return $this->status === PurchaseStatus::Captured ? $this->amount_cents - $this->returned_cents : 0;
    }

    /**
     * @return BelongsTo<Card, $this>
     */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /**
     * @return HasMany<CardRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(CardRefund::class);
    }

    /**
     * @return HasOne<CardDispute, $this>
     */
    public function dispute(): HasOne
    {
        return $this->hasOne(CardDispute::class);
    }
}

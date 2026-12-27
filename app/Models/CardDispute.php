<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Cards\DisputeReason;
use App\Domain\Cards\DisputeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Contestação de uma compra no cartão, o que o mercado chama de chargeback.
 *
 * @property int $id
 * @property string $protocol
 * @property int $card_purchase_id
 * @property DisputeReason $reason
 * @property string|null $description
 * @property int $amount_cents
 * @property DisputeStatus $status
 * @property Carbon $due_on
 * @property int $provisional_transaction_id
 * @property int|null $result_transaction_id
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property Carbon $created_at
 * @property CardPurchase $purchase
 * @property LedgerTransaction $provisional
 * @property LedgerTransaction|null $result
 */
final class CardDispute extends Model
{
    protected $fillable = [
        'protocol',
        'card_purchase_id',
        'reason',
        'description',
        'amount_cents',
        'status',
        'due_on',
        'provisional_transaction_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => DisputeReason::class,
            'amount_cents' => 'integer',
            'status' => DisputeStatus::class,
            'due_on' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CardPurchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(CardPurchase::class, 'card_purchase_id');
    }

    /**
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function provisional(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'provisional_transaction_id');
    }

    /**
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function result(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'result_transaction_id');
    }
}

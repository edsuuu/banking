<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $card_purchase_id
 * @property int $amount_cents
 * @property int $ledger_transaction_id
 * @property LedgerTransaction $transaction
 */
final class CardRefund extends Model
{
    protected $fillable = [
        'card_purchase_id',
        'amount_cents',
        'ledger_transaction_id',
    ];

    /**
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id');
    }
}

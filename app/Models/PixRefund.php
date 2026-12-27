<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $pix_payment_id
 * @property int $ledger_transaction_id
 * @property string $return_id
 * @property int $amount_cents
 * @property string|null $description
 * @property Carbon $created_at
 * @property PixPayment $payment
 * @property LedgerTransaction $transaction
 */
final class PixRefund extends Model
{
    protected $fillable = ['pix_payment_id', 'ledger_transaction_id', 'return_id', 'amount_cents', 'description'];

    /**
     * @return BelongsTo<PixPayment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(PixPayment::class, 'pix_payment_id');
    }

    /**
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id');
    }
}

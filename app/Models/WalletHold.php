<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $wallet_id
 * @property int|null $amount_cents
 * @property int|null $ledger_transaction_id
 * @property string $reason
 * @property string $status
 * @property Carbon|null $expires_at
 * @property Wallet $wallet
 */
final class WalletHold extends Model
{
    protected $fillable = [
        'wallet_id',
        'amount', // Preenchida a partir de amount_cents; a verdade são os centavos
        'amount_cents',
        'ledger_transaction_id',
        'reason',
        'hold_status_id',
        'status',
        'expires_at',
        'released_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'expires_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}

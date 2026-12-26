<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ledger\AccountKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property AccountKind $kind
 * @property int|null $wallet_id
 * @property bool $allow_negative
 * @property int $balance_cents
 */
final class LedgerAccount extends Model
{
    protected $fillable = [
        'code',
        'kind',
        'wallet_id',
        'allow_negative',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AccountKind::class,
            'allow_negative' => 'boolean',
            'balance_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }
}

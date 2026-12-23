<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $idempotency_key
 * @property string $kind
 * @property string $fingerprint
 * @property Carbon $business_date
 * @property int|null $reverses_id
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 */
final class LedgerTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'idempotency_key',
        'kind',
        'fingerprint',
        'business_date',
        'reverses_id',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'business_date' => 'date:Y-m-d',
            'metadata' => 'array',
        ];
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }
}

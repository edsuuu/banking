<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use JsonException;

/**
 * @property int $id
 * @property string $idempotency_key
 * @property string $kind
 * @property string $fingerprint
 * @property Carbon $business_date
 * @property int|null $reverses_id
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Collection<int, LedgerEntry> $entries
 * @property LedgerTransaction|null $reverses
 * @property TransactionType|null $type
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

    public function identifier(): string
    {
        return 'LC-'.str_pad((string) $this->id, 10, '0', STR_PAD_LEFT);
    }

    /**
     * Sai só do que o banco recusa alterar: o mesmo lançamento dá sempre o mesmo código, e outro valor dá outro código.
     *
     * @throws JsonException
     */
    public function authenticationCode(): string
    {
        $entries = $this->entries->sortBy('ledger_account_id')
            ->map(fn (LedgerEntry $entry): array => [$entry->ledger_account_id, $entry->amount_cents])
            ->values()->all();

        $hash = hash('sha256', json_encode([
            $this->idempotency_key,
            $this->kind,
            $this->business_date->toDateString(),
            $this->created_at->toDateTimeString(),
            $this->reverses_id,
            $entries,
        ], JSON_THROW_ON_ERROR));

        return mb_strtoupper(implode('.', str_split(substr($hash, 0, 32), 4)));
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

    /**
     * @return BelongsTo<TransactionType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(TransactionType::class, 'kind', 'code');
    }
}

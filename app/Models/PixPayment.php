<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixOrigin;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $end_to_end_id
 * @property int $ledger_transaction_id
 * @property int|null $payer_wallet_id
 * @property string $payer_name
 * @property string $payer_document
 * @property string $payer_institution
 * @property int|null $receiver_wallet_id
 * @property string $receiver_name
 * @property string $receiver_document
 * @property string $receiver_institution
 * @property string|null $key
 * @property PixOrigin $origin
 * @property string|null $txid
 * @property string|null $description
 * @property int $amount_cents
 * @property int $refunded_cents
 * @property Carbon $created_at
 * @property LedgerTransaction $transaction
 * @property Collection<int, PixRefund> $refunds
 */
final class PixPayment extends Model
{
    protected $fillable = [
        'end_to_end_id',
        'ledger_transaction_id',
        'payer_wallet_id',
        'payer_name',
        'payer_document',
        'payer_institution',
        'receiver_wallet_id',
        'receiver_name',
        'receiver_document',
        'receiver_institution',
        'key',
        'origin',
        'txid',
        'description',
        'amount_cents',
    ];

    protected $attributes = ['refunded_cents' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['origin' => PixOrigin::class];
    }

    public function refundableCents(): int
    {
        return $this->amount_cents - $this->refunded_cents;
    }

    /**
     * Só no Pix por chave: quem pagou por código nunca vê a chave de quem recebeu.
     */
    public function visibleKey(): ?string
    {
        return $this->origin === PixOrigin::Key && ! is_null($this->key) ? PixKey::fromStored($this->key)->format() : null;
    }

    /**
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id');
    }

    /**
     * @return HasMany<PixRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PixRefund::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Blocks\BlockStatus;
use App\Domain\Blocks\BlockType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $wallet_id
 * @property BlockType $type
 * @property BlockStatus $status
 * @property string $reason_code
 * @property string $internal_note
 * @property int|null $amount_cents
 * @property int $pending_cents
 * @property string|null $origin_type
 * @property int|null $origin_id
 * @property int|null $created_by
 * @property int|null $released_by
 * @property Carbon|null $released_at
 * @property string|null $release_note
 * @property Carbon $created_at
 * @property Wallet $wallet
 */
final class AccountBlock extends Model
{
    protected $fillable = [
        'wallet_id',
        'type',
        'status',
        'reason_code',
        'internal_note',
        'amount_cents',
        'pending_cents',
        'origin_type',
        'origin_id',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BlockType::class,
            'status' => BlockStatus::class,
            'amount_cents' => 'integer',
            'pending_cents' => 'integer',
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

    /**
     * @return BelongsToMany<WalletHold, $this>
     */
    public function holds(): BelongsToMany
    {
        return $this->belongsToMany(WalletHold::class, 'account_block_holds');
    }

    public function publicReason(): string
    {
        return (string) (config("blocks.reasons.{$this->reason_code}") ?? config("blocks.case_reasons.{$this->reason_code}", 'conferência do banco'));
    }

    /**
     * O que o bloqueio faz agora: enquanto falta separar, o de valor segura tudo, como o total.
     */
    public function effect(): BlockType
    {
        return $this->type === BlockType::Amount && $this->pending_cents > 0 ? BlockType::Total : $this->type;
    }

    public function heldCents(): int
    {
        return (int) $this->amount_cents - $this->pending_cents;
    }
}

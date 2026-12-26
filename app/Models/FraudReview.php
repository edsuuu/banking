<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fraud\FraudOperation;
use App\Domain\Fraud\ReviewStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $wallet_id
 * @property string $request_key
 * @property FraudOperation $operation
 * @property int $amount_cents
 * @property array<string, mixed> $payload
 * @property int $score
 * @property array<string, string> $hits
 * @property ReviewStatus $status
 * @property int|null $wallet_hold_id
 * @property Carbon|null $expires_on
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property int|null $result_transaction_id
 * @property Carbon $created_at
 * @property Wallet $wallet
 * @property WalletHold|null $hold
 */
final class FraudReview extends Model
{
    protected $fillable = [
        'wallet_id',
        'request_key',
        'operation',
        'amount_cents',
        'payload',
        'score',
        'hits',
        'status',
        'wallet_hold_id',
        'expires_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'operation' => FraudOperation::class,
            'amount_cents' => 'integer',
            'payload' => 'array',
            'score' => 'integer',
            'hits' => 'array',
            'status' => ReviewStatus::class,
            'expires_on' => 'date',
            'decided_at' => 'datetime',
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
     * @return BelongsTo<WalletHold, $this>
     */
    public function hold(): BelongsTo
    {
        return $this->belongsTo(WalletHold::class, 'wallet_hold_id');
    }

    /**
     * Nulo quando o destino é uma loja ou uma conta de outro banco.
     */
    public function destination(): ?Wallet
    {
        return Wallet::query()->whereNotNull('opened_at')->whereKey($this->payload['to_wallet_id'] ?? null)->first();
    }
}

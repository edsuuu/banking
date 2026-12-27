<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Pix\MedSituation;
use App\Domain\Pix\MedStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Contestação de um Pix por golpe, o que o Banco Central chama de MED.
 *
 * @property int $id
 * @property string $protocol
 * @property int $pix_payment_id
 * @property int $payer_wallet_id
 * @property int $receiver_wallet_id
 * @property MedSituation $situation
 * @property string|null $description
 * @property int $requested_cents
 * @property int|null $account_block_id
 * @property MedStatus $status
 * @property Carbon $analysis_due_on
 * @property int $refunded_cents
 * @property int|null $pix_refund_id
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property Carbon $created_at
 * @property PixPayment $payment
 * @property Wallet $payer
 * @property Wallet $receiver
 * @property AccountBlock|null $block
 */
final class PixMedCase extends Model
{
    protected $fillable = [
        'protocol',
        'pix_payment_id',
        'payer_wallet_id',
        'receiver_wallet_id',
        'situation',
        'description',
        'requested_cents',
        'account_block_id',
        'status',
        'analysis_due_on',
    ];

    protected $attributes = ['refunded_cents' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'situation' => MedSituation::class,
            'requested_cents' => 'integer',
            'status' => MedStatus::class,
            'analysis_due_on' => 'date',
            'refunded_cents' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PixPayment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(PixPayment::class, 'pix_payment_id');
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'payer_wallet_id');
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'receiver_wallet_id');
    }

    /**
     * @return BelongsTo<AccountBlock, $this>
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(AccountBlock::class, 'account_block_id');
    }
}

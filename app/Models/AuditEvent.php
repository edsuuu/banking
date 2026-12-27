<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Audit\AuditAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $occurred_at
 * @property string $actor_type
 * @property int|null $actor_id
 * @property string|null $actor_role
 * @property string $event
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property int|null $wallet_id
 * @property string|null $reason
 * @property string $before
 * @property string $after
 * @property string|null $ip
 * @property string|null $request_id
 * @property string $previous_hash
 * @property string $hash
 */
final class AuditEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'occurred_at',
        'actor_type',
        'actor_id',
        'actor_role',
        'event',
        'subject_type',
        'subject_id',
        'wallet_id',
        'reason',
        'before',
        'after',
        'ip',
        'request_id',
        'previous_hash',
        'hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'actor_id' => 'integer',
            'subject_id' => 'integer',
            'wallet_id' => 'integer',
        ];
    }

    /**
     * A contestação de um Pix é gravada na conta de quem pagou, mas a que ela bloqueia é a de quem recebeu.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeOfAccount(Builder $query, int $walletId): Builder
    {
        return $query->where(fn (Builder $event): Builder => $event
            ->where('wallet_id', $walletId)
            ->orWhere(fn (Builder $case): Builder => $case
                ->where('subject_type', 'pix_med_case')
                ->whereIn('subject_id', PixMedCase::query()->select('id')->where('receiver_wallet_id', $walletId))));
    }

    public function label(): string
    {
        return AuditAction::tryFrom($this->event)?->label() ?? $this->event;
    }
}

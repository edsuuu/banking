<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Consortium\ContemplationForm;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $consortium_group_id
 * @property int $number
 * @property int|null $wallet_id
 * @property CarbonImmutable|null $joined_on
 * @property int|null $contemplated_assembly
 * @property ContemplationForm|null $contemplation_form
 * @property int|null $credit_transaction_id
 * @property int|null $refund_cents
 * @property int|null $reserve_share_cents
 * @property ConsortiumGroup $group
 * @property Collection<int, ConsortiumInstallment> $installments
 * @property Collection<int, ConsortiumBid> $bids
 */
final class ConsortiumQuota extends Model
{
    protected $fillable = ['number'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'joined_on' => 'immutable_date:Y-m-d',
            'contemplated_assembly' => 'integer',
            'contemplation_form' => ContemplationForm::class,
            'refund_cents' => 'integer',
            'reserve_share_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ConsortiumGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ConsortiumGroup::class, 'consortium_group_id');
    }

    /**
     * @return HasMany<ConsortiumInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(ConsortiumInstallment::class)->orderBy('number');
    }

    /**
     * @return HasMany<ConsortiumBid, $this>
     */
    public function bids(): HasMany
    {
        return $this->hasMany(ConsortiumBid::class)->orderByDesc('id');
    }

    public function isContemplated(): bool
    {
        return ! is_null($this->contemplated_assembly);
    }

    /**
     * Só no encerramento: a cota em atraso que não foi contemplada recebe de volta o que pagou ao fundo comum.
     */
    public function isExcluded(): bool
    {
        return ! is_null($this->refund_cents);
    }
}

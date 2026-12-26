<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A ata: como o grupo estava antes, a ordem sorteada, quem não concorreu e como os fundos ficaram.
 *
 * @property int $id
 * @property int $consortium_group_id
 * @property int $number
 * @property CarbonImmutable $held_on
 * @property string $seed
 * @property list<int> $draw_order
 * @property list<int> $disqualified
 * @property int $current_count
 * @property int $overdue_count
 * @property int $contemplated_count
 * @property int $fund_before_cents
 * @property int $reserve_before_cents
 * @property int $fund_after_cents
 * @property int $reserve_after_cents
 * @property int $reserve_used_cents
 * @property int $advance_cents
 * @property ConsortiumGroup $group
 */
final class ConsortiumAssembly extends Model
{
    protected $fillable = [
        'number',
        'held_on',
        'seed',
        'draw_order',
        'disqualified',
        'current_count',
        'overdue_count',
        'contemplated_count',
        'fund_before_cents',
        'reserve_before_cents',
        'fund_after_cents',
        'reserve_after_cents',
        'reserve_used_cents',
        'advance_cents',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'held_on' => 'immutable_date:Y-m-d',
            'draw_order' => 'array',
            'disqualified' => 'array',
            'current_count' => 'integer',
            'overdue_count' => 'integer',
            'contemplated_count' => 'integer',
            'fund_before_cents' => 'integer',
            'reserve_before_cents' => 'integer',
            'fund_after_cents' => 'integer',
            'reserve_after_cents' => 'integer',
            'reserve_used_cents' => 'integer',
            'advance_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ConsortiumGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ConsortiumGroup::class, 'consortium_group_id');
    }
}

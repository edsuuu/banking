<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $wallet_id
 * @property string $period
 * @property int $cents
 * @property int|null $pending_cents
 * @property Carbon|null $effective_at
 */
final class PixLimit extends Model
{
    protected $fillable = ['wallet_id', 'period', 'cents', 'pending_cents', 'effective_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['effective_at' => 'datetime'];
    }
}

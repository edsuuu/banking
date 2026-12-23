<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $wallet_id
 * @property PixKeyType $type
 * @property string $key
 * @property Wallet $wallet
 */
final class PixKeyRegistration extends Model
{
    protected $table = 'pix_keys';

    protected $fillable = ['wallet_id', 'type', 'key'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => PixKeyType::class];
    }

    public function format(): string
    {
        return PixKey::fromStored($this->key)->format();
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}

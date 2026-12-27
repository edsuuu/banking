<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Cards\CardStatus;
use App\Domain\Cards\DisputeStatus;
use App\Domain\Cards\InvoiceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $wallet_id
 * @property string $last4
 * @property CardStatus $status
 * @property int $limit_cents
 * @property int $used_cents
 * @property int $closing_day
 * @property Carbon $created_at
 * @property Wallet $wallet
 */
final class Card extends Model
{
    protected $fillable = [
        'wallet_id',
        'last4',
        'status',
        'limit_cents',
        'closing_day',
    ];

    protected $attributes = ['used_cents' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CardStatus::class,
            'limit_cents' => 'integer',
            'used_cents' => 'integer',
            'closing_day' => 'integer',
        ];
    }

    /**
     * Toda operação do cartão começa por aqui, dentro da transação: é a trava que as põe em fila. Depois dela vêm a
     * conta do cliente e as do banco, nessa ordem.
     */
    public static function lock(int $cardId): self
    {
        return self::query()->whereKey($cardId)->lockForUpdate()->sole();
    }

    public function ledgerCode(): string
    {
        return "card_receivable:{$this->id}";
    }

    /**
     * Positivo é crédito da pessoa, negativo é dívida.
     */
    public function balanceCents(): int
    {
        return (int) LedgerAccount::query()->where('code', $this->ledgerCode())->value('balance_cents');
    }

    /**
     * O que ainda espera decisão. Está no saldo como crédito provisório e continua tomando limite.
     */
    public function contestedCents(): int
    {
        return (int) CardDispute::query()->where('status', DisputeStatus::Open)->whereRelation('purchase', 'card_id', $this->id)->sum('amount_cents');
    }

    public function openInvoice(): CardInvoice
    {
        return $this->invoices()->where('status', InvoiceStatus::Open)->sole();
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * @return HasMany<CardInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(CardInvoice::class);
    }

    /**
     * @return HasMany<CardPurchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(CardPurchase::class);
    }
}

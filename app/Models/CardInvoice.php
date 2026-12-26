<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Cards\InvoiceStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $card_id
 * @property int $number
 * @property CarbonImmutable $closes_on
 * @property CarbonImmutable $due_on
 * @property InvoiceStatus $status
 * @property int|null $paid_transaction_id
 * @property Card $card
 * @property Collection<int, CardInvoiceItem> $items
 */
final class CardInvoice extends Model
{
    protected $fillable = [
        'card_id',
        'number',
        'closes_on',
        'due_on',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'closes_on' => 'immutable_date:Y-m-d',
            'due_on' => 'immutable_date:Y-m-d',
            'status' => InvoiceStatus::class,
        ];
    }

    /**
     * A fatura de alguns meses depois desta. Nasce agendada quando ainda não existe.
     */
    public function following(int $months): self
    {
        if ($months === 0) {
            return $this;
        }

        $closesOn = $this->closes_on->addMonthsNoOverflow($months);

        return self::query()->firstOrCreate(['card_id' => $this->card_id, 'number' => $this->number + $months], [
            'closes_on' => $closesOn,
            'due_on' => $closesOn->addDays(config('cards.due_days')),
            'status' => InvoiceStatus::Scheduled,
        ]);
    }

    /**
     * Positivo é o que a pessoa deve nesta fatura.
     */
    public function totalCents(): int
    {
        return (int) $this->items()->sum('amount_cents');
    }

    /**
     * Como a tela chama a fatura: pelo mês em que fecha, que nunca se repete. O vencimento pode cair duas vezes no mesmo mês.
     */
    public function month(): string
    {
        return $this->closes_on->format('m/Y');
    }

    /**
     * @return BelongsTo<Card, $this>
     */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /**
     * @return HasMany<CardInvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CardInvoiceItem::class)->oldest('id');
    }
}

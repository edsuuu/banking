<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Cards\InvoiceItemKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $card_invoice_id
 * @property int|null $card_purchase_id
 * @property int|null $installment_number
 * @property InvoiceItemKind $kind
 * @property int $amount_cents
 * @property string $description
 * @property int|null $ledger_transaction_id
 * @property CarbonImmutable $posted_on
 * @property CardInvoice $invoice
 */
final class CardInvoiceItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'card_invoice_id',
        'card_purchase_id',
        'installment_number',
        'kind',
        'amount_cents',
        'description',
        'ledger_transaction_id',
        'posted_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'installment_number' => 'integer',
            'kind' => InvoiceItemKind::class,
            'amount_cents' => 'integer',
            'posted_on' => 'immutable_date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<CardInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CardInvoice::class, 'card_invoice_id');
    }
}

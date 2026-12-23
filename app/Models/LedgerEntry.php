<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $ledger_transaction_id
 * @property int $ledger_account_id
 * @property int $amount_cents
 * @property int $balance_after_cents
 * @property string $memo
 * @property LedgerTransaction $transaction
 * @property LedgerAccount $account
 */
final class LedgerEntry extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'ledger_transaction_id',
        'ledger_account_id',
        'amount_cents',
        'balance_after_cents',
        'memo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'balance_after_cents' => 'integer',
        ];
    }

    public function formattedAmount(): string
    {
        return ($this->amount_cents > 0 ? '+ ' : '- ').(new Money(abs($this->amount_cents)))->format();
    }

    public function formattedBalance(): string
    {
        return (new Money($this->balance_after_cents))->format();
    }

    /**
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id');
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }
}

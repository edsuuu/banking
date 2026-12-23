<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $wallet_id
 * @property int|null $amount_cents
 * @property int|null $ledger_transaction_id
 * @property string $method
 * @property string $status
 * @property array<string, string|null> $bank_account
 * @property string|null $failure_reason
 * @property Carbon $created_at
 * @property Wallet $wallet
 * @property WithdrawalMethod|null $withdrawalMethod
 * @property TransactionStatus|null $transactionStatus
 * @property-read string $formatted_bank_account
 */
final class WithdrawalRequest extends Model
{
    protected $fillable = [
        'wallet_id',
        'amount', // Preenchida a partir de amount_cents; a verdade são os centavos
        'amount_cents',
        'ledger_transaction_id',
        'withdrawal_method_id',
        'transaction_status_id',
        'method',
        'status',
        'bank_account',
        'processed_at',
        'failure_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'bank_account' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * @return BelongsTo<WithdrawalMethod, $this>
     */
    public function withdrawalMethod(): BelongsTo
    {
        return $this->belongsTo(WithdrawalMethod::class);
    }

    /**
     * @return BelongsTo<TransactionStatus, $this>
     */
    public function transactionStatus(): BelongsTo
    {
        return $this->belongsTo(TransactionStatus::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function formattedAmount(): string
    {
        return (new Money((int) $this->amount_cents))->format();
    }

    public function getFormattedBankAccountAttribute(): string
    {
        return sprintf(
            '%s - Ag: %s | CC: %s',
            $this->bank_account['bank_name'] ?? 'N/A',
            $this->bank_account['agency'] ?? 'N/A',
            $this->bank_account['account'] ?? 'N/A'
        );
    }
}

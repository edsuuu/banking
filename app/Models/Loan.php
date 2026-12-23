<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Debts\AgreementStatus;
use App\Domain\Loans\AmortizationSystem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $wallet_id
 * @property int $ledger_transaction_id
 * @property AmortizationSystem $system
 * @property int $principal_cents
 * @property int $iof_daily_cents
 * @property int $iof_additional_cents
 * @property int $monthly_rate_ppm
 * @property int $effective_cost_ppm
 * @property int $late_fee_ppm
 * @property int $late_interest_monthly_ppm
 * @property CarbonImmutable $contracted_on
 * @property CarbonImmutable|null $settled_on
 * @property CarbonImmutable $created_at
 * @property Wallet $wallet
 * @property Collection<int, LoanInstallment> $installments
 * @property Collection<int, DebtAgreement> $agreements
 */
final class Loan extends Model
{
    protected $fillable = [
        'wallet_id',
        'ledger_transaction_id',
        'system',
        'principal_cents',
        'iof_daily_cents',
        'iof_additional_cents',
        'monthly_rate_ppm',
        'effective_cost_ppm',
        'late_fee_ppm',
        'late_interest_monthly_ppm',
        'contracted_on',
        'settled_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'system' => AmortizationSystem::class,
            'principal_cents' => 'integer',
            'iof_daily_cents' => 'integer',
            'iof_additional_cents' => 'integer',
            'monthly_rate_ppm' => 'integer',
            'effective_cost_ppm' => 'integer',
            'late_fee_ppm' => 'integer',
            'late_interest_monthly_ppm' => 'integer',
            'contracted_on' => 'immutable_date:Y-m-d',
            'settled_on' => 'immutable_date:Y-m-d',
            'created_at' => 'immutable_datetime',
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
     * @return HasMany<LoanInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('number');
    }

    /**
     * Os que foram aceitos. Proposta ainda não muda nada no contrato.
     *
     * @return HasMany<DebtAgreement, $this>
     */
    public function agreements(): HasMany
    {
        return $this->hasMany(DebtAgreement::class)->where('status', '!=', AgreementStatus::Proposed)->orderBy('id');
    }

    public function identifier(): string
    {
        return 'EMP-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function iofCents(): int
    {
        return $this->iof_daily_cents + $this->iof_additional_cents;
    }
}

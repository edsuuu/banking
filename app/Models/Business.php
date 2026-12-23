<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Business extends Model
{
    protected $fillable = [
        'plan_id',
        'tax_id',
        'company_type',
        'legal_name',
        'trading_name',
        'notification_settings',
    ];

    protected $casts = [
        'notification_settings' => 'array',
    ];

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /**
     * @return HasOne<Address, $this>
     */
    public function primaryAddress(): HasOne
    {
        return $this->hasOne(Address::class)->where('is_primary', true);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return HasOne<Wallet, $this>
     */
    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class);
    }

    /**
     * @return HasOne<BankAccount, $this>
     */
    public function activeBankAccount(): HasOne
    {
        return $this->hasOne(BankAccount::class)->where('is_active', true);
    }

    public function holderName(): string
    {
        return $this->legal_name ?? $this->users()->oldest('id')->value('name') ?? 'Titular sem nome';
    }
}

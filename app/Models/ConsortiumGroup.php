<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Consortium\QuotaPlan;
use App\Domain\Loans\BankCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property int $credit_cents
 * @property int $months
 * @property int $quota_count
 * @property int $admin_fee_ppm
 * @property int $reserve_ppm
 * @property CarbonImmutable $first_due_date
 * @property int $held_assemblies
 * @property CarbonImmutable|null $closed_on
 * @property Collection<int, ConsortiumQuota> $quotas
 * @property Collection<int, ConsortiumAssembly> $assemblies
 */
final class ConsortiumGroup extends Model
{
    protected $fillable = [
        'name',
        'credit_cents',
        'months',
        'quota_count',
        'admin_fee_ppm',
        'reserve_ppm',
        'first_due_date',
    ];

    protected $attributes = ['held_assemblies' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credit_cents' => 'integer',
            'months' => 'integer',
            'quota_count' => 'integer',
            'admin_fee_ppm' => 'integer',
            'reserve_ppm' => 'integer',
            'first_due_date' => 'immutable_date:Y-m-d',
            'held_assemblies' => 'integer',
            'closed_on' => 'immutable_date:Y-m-d',
        ];
    }

    // ponytail: uma trava por grupo põe em fila adesão, parcela, lance e assembleia. Se um grupo muito grande demorar
    // a debitar todo mundo no vencimento, travar por cota e deixar a do grupo só para a assembleia.
    public static function locked(int $groupId): self
    {
        return self::query()->lockForUpdate()->findOrFail($groupId);
    }

    /**
     * @return HasMany<ConsortiumQuota, $this>
     */
    public function quotas(): HasMany
    {
        return $this->hasMany(ConsortiumQuota::class)->orderBy('number');
    }

    /**
     * @return HasMany<ConsortiumAssembly, $this>
     */
    public function assemblies(): HasMany
    {
        return $this->hasMany(ConsortiumAssembly::class)->orderBy('number');
    }

    public function isClosed(): bool
    {
        return ! is_null($this->closed_on);
    }

    public function nextAssembly(): int
    {
        return $this->held_assemblies + 1;
    }

    /**
     * A parcela sempre vence em dia de banco aberto. Se caísse num feriado, a pessoa teria até o dia útil seguinte
     * para pagar, e a assembleia já teria deixado a cota dela de fora.
     */
    public function dueDate(int $number): CarbonImmutable
    {
        return CarbonImmutable::instance((new BankCalendar(config('loans.holidays')))->onOrAfter($this->first_due_date->addMonthsNoOverflow($number - 1)));
    }

    public function assemblyDate(int $number): CarbonImmutable
    {
        return $this->dueDate($number)->addDay();
    }

    /**
     * As parcelas de quem entra agora: o total é o mesmo, dividido pelas assembleias que faltam.
     *
     * @return non-empty-list<array{fund_cents: int, reserve_cents: int, fee_cents: int}>
     */
    public function planForNewQuota(): array
    {
        return QuotaPlan::installments($this->credit_cents, $this->admin_fee_ppm, $this->reserve_ppm, $this->months - $this->held_assemblies);
    }

    public function fundCents(): int
    {
        return $this->balanceOf('consortium_fund');
    }

    public function reserveCents(): int
    {
        return $this->balanceOf('consortium_reserve');
    }

    /**
     * O que o banco pôs no grupo porque uma cota contemplada parou de pagar.
     */
    public function advanceCents(): int
    {
        return -$this->balanceOf('consortium_receivable');
    }

    private function balanceOf(string $kind): int
    {
        return (int) LedgerAccount::query()->where('code', "{$kind}:{$this->id}")->value('balance_cents');
    }
}

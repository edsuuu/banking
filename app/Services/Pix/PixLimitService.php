<?php

declare(strict_types=1);

namespace App\Services\Pix;

use App\Domain\Money;
use App\Domain\Pix\PixLimitPeriod;
use App\Domain\Pix\PixParty;
use App\Exceptions\Wallet\WalletException;
use App\Models\PixLimit;
use App\Models\Wallet;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\RecentConfirmation;
use App\Services\Ledger\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class PixLimitService
{
    public function __construct(private BusinessDate $businessDate, private PixDirectoryService $directory) {}

    /**
     * Chame dentro da transação que move o dinheiro, depois do lançamento: se o limite não deixa, tudo se desfaz.
     *
     * @throws WalletException
     */
    public function consume(Wallet $wallet, PixParty $receiver, int $cents): void
    {
        $this->spend($wallet, $this->periodFor($receiver), $cents);
    }

    /**
     * Sem isto, a transferência por agência e conta seria a porta dos fundos do limite noturno.
     *
     * @throws WalletException
     */
    public function consumeTransfer(Wallet $from, Wallet $to, int $cents): void
    {
        if ($this->isNight() && ! $this->directory->partyOf($from)->isCompany && ! $this->directory->partyOf($to)->isCompany) {
            $this->spend($from, PixLimitPeriod::TransferNight, $cents);
        }
    }

    public function periodFor(PixParty $receiver): PixLimitPeriod
    {
        return match (true) {
            $receiver->isCompany => PixLimitPeriod::Business,
            $this->isNight() => PixLimitPeriod::Night,
            default => PixLimitPeriod::Day,
        };
    }

    public function remaining(Wallet $wallet, PixLimitPeriod $period): int
    {
        $used = (int) DB::table('pix_limit_usages')->where($this->usageKey($wallet, $period))->value('used_cents');

        return max(0, $this->limit($wallet, $period) - $used);
    }

    /**
     * O aumento vale por si quando a hora chega: não depende de rotina que pode não rodar.
     */
    public function limit(Wallet $wallet, PixLimitPeriod $period): int
    {
        $period = $period === PixLimitPeriod::TransferNight ? PixLimitPeriod::Night : $period;
        $limit = $this->stored($wallet, $period);

        return match (true) {
            is_null($limit) => config("pix.limits.{$period->value}"),
            ! is_null($limit->pending_cents) && $limit->effective_at?->lessThanOrEqualTo($this->now()) => $limit->pending_cents,
            default => $limit->cents,
        };
    }

    /**
     * O aumento que ainda não vale, para mostrar na tela.
     */
    public function pending(Wallet $wallet, PixLimitPeriod $period): ?PixLimit
    {
        $limit = $this->stored($wallet, $period);

        return is_null($limit?->pending_cents) || $limit->effective_at?->lessThanOrEqualTo($this->now()) ? null : $limit;
    }

    /**
     * Reduzir vale já e derruba o aumento que esperava. Aumentar espera, e pedir o mesmo aumento de novo não reinicia o prazo.
     *
     * @throws WalletException
     */
    public function change(Wallet $wallet, PixLimitPeriod $period, int $cents, RecentConfirmation $confirmation): void
    {
        if (! in_array($period, PixLimitPeriod::ADJUSTABLE, true) || $cents < 0) {
            throw new WalletException('Esse limite não pode ser ajustado.');
        }

        DB::transaction(function () use ($wallet, $period, $cents): void {
            // Trava a conta: um aumento e uma redução juntos não podem partir do mesmo limite lido.
            Wallet::query()->whereKey($wallet->id)->update(['updated_at' => now()]);
            $current = $this->limit($wallet, $period);

            if ($cents > $current && $this->pending($wallet, $period)?->pending_cents === $cents) {
                return;
            }

            PixLimit::query()->updateOrCreate(['wallet_id' => $wallet->id, 'period' => $period->value], $cents > $current
                ? ['cents' => $current, 'pending_cents' => $cents, 'effective_at' => $this->now()->addHours(config('pix.limits.raise_hours'))]
                : ['cents' => $cents, 'pending_cents' => null, 'effective_at' => null]);
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    public function isNight(): bool
    {
        return $this->now()->hour >= config('pix.limits.night_starts_at') || $this->now()->hour < config('pix.limits.night_ends_at');
    }

    /**
     * Aviso para a conferência. Quem decide é o consume(), na hora de mover o dinheiro.
     *
     * @throws WalletException
     */
    public function assertFits(Wallet $wallet, PixLimitPeriod $period, int $cents): void
    {
        $remaining = $this->remaining($wallet, $period);

        if ($cents <= $remaining) {
            return;
        }

        $text = Money::label($remaining);

        throw new WalletException(match ($period) {
            PixLimitPeriod::Business => "Passa do seu limite de Pix para empresas. Restam {$text} hoje.",
            PixLimitPeriod::TransferNight => "À noite, a transferência entre pessoas segue o seu limite noturno. Restam {$text} {$this->periodEnd()}.",
            default => "Passa do seu limite de Pix para pessoas neste período. Restam {$text} {$this->periodEnd()}.",
        });
    }

    public function periodEnd(): string
    {
        return 'até as '.config($this->isNight() ? 'pix.limits.night_ends_at' : 'pix.limits.night_starts_at').'h';
    }

    // A decisão mora no WHERE: quarenta Pix juntos leriam o mesmo uso e passariam todos.
    private function spend(Wallet $wallet, PixLimitPeriod $period, int $cents): void
    {
        $key = $this->usageKey($wallet, $period);
        DB::table('pix_limit_usages')->insertOrIgnore([...$key, 'used_cents' => 0]);

        $updated = DB::table('pix_limit_usages')
            ->where($key)
            ->whereRaw('used_cents + ? <= ?', [$cents, $this->limit($wallet, $period)])
            ->increment('used_cents', $cents);

        if ($updated !== 1) {
            $this->assertFits($wallet, $period, $cents);

            throw new WalletException('Seu limite mudou enquanto o pedido chegava. Tente de novo.');
        }
    }

    /**
     * A madrugada pertence à noite que começou na véspera. Pela data do relógio, o limite zeraria à meia-noite e
     * a mesma noite deixaria passar o dobro.
     *
     * @return array{wallet_id: int, period: string, day: string}
     */
    private function usageKey(Wallet $wallet, PixLimitPeriod $period): array
    {
        $now = $this->now();
        $isNightPeriod = in_array($period, [PixLimitPeriod::Night, PixLimitPeriod::TransferNight], true);
        $day = $isNightPeriod && $now->hour < config('pix.limits.night_ends_at') ? $now->subDay() : $now;

        return ['wallet_id' => $wallet->id, 'period' => $period->value, 'day' => $day->toDateString()];
    }

    private function stored(Wallet $wallet, PixLimitPeriod $period): ?PixLimit
    {
        return PixLimit::query()->where('wallet_id', $wallet->id)->where('period', $period->value)->first();
    }

    // Hora do relógio no dia do banco: avançar um dia no simulador também passa as 24 horas do aumento.
    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now()->setDateFrom($this->businessDate->today());
    }
}

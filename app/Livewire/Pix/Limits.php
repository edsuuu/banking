<?php

declare(strict_types=1);

namespace App\Livewire\Pix;

use App\Domain\Money;
use App\Domain\Pix\PixLimitPeriod;
use App\Livewire\Concerns\MovesMoney;
use App\Models\Wallet;
use App\Services\Pix\PixLimitService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Limits extends Component
{
    use MovesMoney;

    public string $day = '';

    public string $night = '';

    public string $business = '';

    public function mount(PixLimitService $limits): void
    {
        foreach (PixLimitPeriod::ADJUSTABLE as $period) {
            $this->{$period->value} = Money::digits($limits->limit($this->account(), $period));
        }
    }

    public function save(PixLimitService $limits, string $name): void
    {
        $period = PixLimitPeriod::tryFrom($name);
        abort_unless(in_array($period, PixLimitPeriod::ADJUSTABLE, true), 404);

        $wallet = $this->account();
        $this->limitActions($name);
        $cents = $this->cents($name, 0);
        $confirmation = $this->confirmation();

        if (is_null($confirmation)) {
            return;
        }

        $this->moveMoney($name, fn () => $limits->change($wallet, $period, $cents, $confirmation));

        session()->flash("pix-limit-{$name}", is_null($limits->pending($wallet, $period)) ? 'Seu novo limite já está valendo.' : '');
    }

    /**
     * @return array{name: string, limit: string, remaining: string, pending: string|null, saved: string}
     */
    private function row(PixLimitService $limits, Wallet $wallet, PixLimitPeriod $period): array
    {
        $pending = $limits->pending($wallet, $period);

        return [
            'name' => $period->value,
            'limit' => Money::label($limits->limit($wallet, $period)),
            'remaining' => Money::label($limits->remaining($wallet, $period)),
            'pending' => is_null($pending) ? null : 'Seu novo limite de '.Money::label((int) $pending->pending_cents)." vale a partir de {$pending->effective_at?->format('d/m/Y \à\s H:i')}.",
            'saved' => (string) session("pix-limit-{$period->value}"),
        ];
    }

    public function render(PixLimitService $limits): View
    {
        $wallet = $this->account();

        return view('livewire.pix.limits', [
            'dayRow' => $this->row($limits, $wallet, PixLimitPeriod::Day),
            'nightRow' => $this->row($limits, $wallet, PixLimitPeriod::Night),
            'businessRow' => $this->row($limits, $wallet, PixLimitPeriod::Business),
            'isNight' => $limits->isNight(),
            'hour' => (int) now()->format('G'),
            'nightStart' => config('pix.limits.night_starts_at'),
            'nightEnd' => config('pix.limits.night_ends_at'),
        ]);
    }
}

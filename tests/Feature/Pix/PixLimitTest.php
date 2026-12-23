<?php

declare(strict_types=1);

namespace Tests\Feature\Pix;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixLimitPeriod;
use App\Domain\Pix\PixParty;
use App\Exceptions\Wallet\WalletException;
use App\Services\Bank\BusinessDate;
use App\Services\Pix\PixLimitService;
use App\Services\Wallet\WalletService;
use PHPUnit\Framework\Attributes\TestWith;

final class PixLimitTest extends PixTestCase
{
    #[TestWith(['19:59:59', PixLimitPeriod::Day])]
    #[TestWith(['20:00:00', PixLimitPeriod::Night])]
    #[TestWith(['23:59:59', PixLimitPeriod::Night])]
    #[TestWith(['00:00:00', PixLimitPeriod::Night])]
    #[TestWith(['05:59:59', PixLimitPeriod::Night])]
    #[TestWith(['06:00:00', PixLimitPeriod::Day])]
    public function test_the_period_turns_at_eight_and_at_six(string $time, PixLimitPeriod $expected): void
    {
        $this->travelTo("2026-12-23 {$time}");

        $this->assertSame($expected, $this->limits()->periodFor($this->person()));
        $this->assertSame(PixLimitPeriod::Business, $this->limits()->periodFor(new PixParty('Loja', '12.345.678/0001-95', '', '')));
    }

    public function test_midnight_does_not_give_the_night_limit_back(): void
    {
        $key = $this->keyOf($this->bruno);

        $this->travelTo('2026-12-23 23:59:00');
        $this->send($key, 70000, 'antes');
        $this->travelTo('2026-12-24 00:00:00');
        $this->assertRefused(fn () => $this->send($key, 30001, 'passa'), 'R$ 300,00 até as 6h');
        $this->send($key, 30000, 'cabe');
        $this->travelTo('2026-12-24 05:59:59');
        $this->assertRefused(fn () => $this->send($key, 1, 'fim'), 'R$ 0,00');
        $this->travelTo('2026-12-24 06:00:00');
        $this->send($key, 1, 'dia');
        $this->travelTo('2026-12-24 20:00:00');
        $this->send($key, 100000, 'noite seguinte');

        $this->assertSame(500000 - 200001, $this->cents($this->marina));
    }

    public function test_companies_have_their_own_limit_day_and_night(): void
    {
        config(['pix.limits.business' => 150000, 'pix.limits.night' => 1000]);
        $company = PixKey::fromStored('11222333000181');

        $this->send($company, 100000, 'a');
        $this->travelTo('2026-12-23 21:00:00');
        $this->assertRefused(fn () => $this->send($company, 50001, 'b'), 'para empresas. Restam R$ 500,00 hoje');
        $this->send($company, 50000, 'c');
        $this->send($this->keyOf($this->bruno), 1000, 'd');
        $this->travelTo('2026-12-24 00:00:00');
        $this->send($company, 150000, 'e');

        $this->assertSame(500000 - 301000, $this->cents($this->marina));
    }

    public function test_lowering_counts_now_and_raising_counts_after_a_day(): void
    {
        $wallet = $this->walletOf($this->marina);
        $this->limits()->change($wallet, PixLimitPeriod::Day, 20000, $this->confirmation());
        $this->assertSame(20000, $this->limits()->limit($wallet, PixLimitPeriod::Day));

        $this->limits()->change($wallet, PixLimitPeriod::Day, 90000, $this->confirmation());
        $this->travelTo('2026-12-23 23:00:00');
        $this->limits()->change($wallet, PixLimitPeriod::Day, 90000, $this->confirmation());
        $this->travelTo('2026-12-24 13:59:59');
        $this->assertSame(20000, $this->limits()->limit($wallet, PixLimitPeriod::Day));
        $this->assertNotNull($this->limits()->pending($wallet, PixLimitPeriod::Day));

        $this->travelTo('2026-12-24 14:00:00');
        $this->assertSame(90000, $this->limits()->limit($wallet, PixLimitPeriod::Day));
        $this->assertNull($this->limits()->pending($wallet, PixLimitPeriod::Day));

        $this->limits()->change($wallet, PixLimitPeriod::Day, 95000, $this->confirmation());
        $this->assertSame(90000, $this->limits()->limit($wallet, PixLimitPeriod::Day));
    }

    public function test_lowering_cancels_the_raise_that_was_waiting(): void
    {
        $wallet = $this->walletOf($this->marina);
        $this->limits()->change($wallet, PixLimitPeriod::Night, 900000, $this->confirmation());
        $this->limits()->change($wallet, PixLimitPeriod::Night, 0, $this->confirmation());
        $this->travel(3)->days();

        $this->assertSame(0, $this->limits()->limit($wallet, PixLimitPeriod::Night));
        $this->travelTo('2026-12-26 21:00:00');
        $this->assertRefused(fn () => $this->send($this->keyOf($this->bruno), 1), 'R$ 0,00');
    }

    public function test_a_day_of_the_simulator_also_passes_the_waiting_time(): void
    {
        $wallet = $this->walletOf($this->marina);
        $this->limits()->change($wallet, PixLimitPeriod::Day, 900000, $this->confirmation());
        app(BusinessDate::class)->advance(1);

        $this->assertSame(900000, $this->limits()->limit($wallet, PixLimitPeriod::Day));
    }

    public function test_a_transfer_between_people_at_night_follows_the_night_limit_on_its_own_count(): void
    {
        $this->travelTo('2026-12-23 22:00:00');
        $transfer = fn (int $cents, string $key) => app(WalletService::class)->transfer($this->walletOf($this->marina), $this->walletOf($this->bruno), $cents, $key, $this->confirmation());

        $transfer(100000, 'a');
        $transfer(100000, 'a');
        $this->assertRefused(fn () => $transfer(1, 'b'), 'segue o seu limite noturno. Restam R$ 0,00');
        $this->send($this->keyOf($this->bruno), 100000);
        $this->travelTo('2026-12-24 06:00:00');
        $transfer(200000, 'c');

        $this->assertSame(100000, $this->cents($this->marina));
    }

    private function limits(): PixLimitService
    {
        return app(PixLimitService::class);
    }

    private function person(): PixParty
    {
        return new PixParty('Bruno', '529.982.247-25', '', '');
    }

    private function assertRefused(callable $operation, string $message): void
    {
        try {
            $operation();
        } catch (WalletException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail("Era para recusar com: {$message}");
    }
}

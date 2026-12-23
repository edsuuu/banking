<?php

declare(strict_types=1);

namespace Tests\Feature\Pix;

use App\Exceptions\Wallet\WalletException;
use App\Models\LedgerEntry;
use App\Models\PixPayment;
use App\Models\PixRefund;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
use App\Services\Wallet\WalletService;

final class PixRefundTest extends PixTestCase
{
    private PixPayment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->payment = $this->send($this->keyOf($this->bruno), 50000);
    }

    public function test_the_receiver_gives_back_in_parts_up_to_the_amount(): void
    {
        $this->refund(20000, 'a');
        $this->refund(30000, 'b');
        $this->assertSame([500000, 10000], [$this->cents($this->marina), $this->cents($this->bruno)]);

        $this->assertRefused(1, 'c', 'O valor passa do que resta devolver: R$ 0,00');
        $this->assertSame([500000, 10000], [$this->cents($this->marina), $this->cents($this->bruno)]);
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_the_same_refund_repeated_counts_once_and_the_rest_stays_refundable(): void
    {
        $first = $this->refund(20000, 'mesma');

        $this->assertTrue($first->is($this->refund(20000, 'mesma')));
        $this->assertSame([20000, 1], [$this->payment->refresh()->refunded_cents, PixRefund::query()->count()]);
        $this->refund(30000, 'resto');
        $this->assertSame(50000, $this->payment->refresh()->refunded_cents);
    }

    public function test_the_refund_points_to_the_original_on_both_statements(): void
    {
        $refund = $this->refund(20000, 'a');

        $this->assertMatchesRegularExpression('/^D99999999202612231700[A-Za-z0-9]{11}$/D', $refund->return_id);
        $this->assertDatabaseHas('ledger_transactions', ['id' => $refund->ledger_transaction_id, 'reverses_id' => $this->payment->ledger_transaction_id]);
        $memos = LedgerEntry::query()->where('ledger_transaction_id', $refund->ledger_transaction_id)->orderBy('amount_cents')->pluck('memo')->all();
        $this->assertSame(['Devolução para Marina Costa, do Pix de 23/12/2026 às 14:00', 'Devolução de Bruno Dias, do Pix de 23/12/2026 às 14:00'], $memos);
    }

    public function test_the_ninetieth_day_still_counts_and_the_next_does_not(): void
    {
        $this->travelTo('2027-03-23 23:59:59');
        $this->refund(100, 'a');
        $this->travelTo('2027-03-24 00:00:00');
        $this->assertRefused(100, 'b', 'Já passou o prazo de 90 dias');

        $this->assertTrue($this->refund(100, 'a')->wasRecentlyCreated === false);
        $this->assertSame(100, $this->payment->refresh()->refunded_cents);
    }

    public function test_without_balance_the_refund_says_so_and_leaves_nothing(): void
    {
        app(WalletService::class)->transfer($this->walletOf($this->bruno), $this->walletOf($this->marina), 55000, 'gastou', $this->confirmation());

        $this->assertRefused(50000, 'a', 'Devolução não concluída. Saldo insuficiente');
        $this->assertSame([0, 0], [$this->payment->refresh()->refunded_cents, PixRefund::query()->count()]);
    }

    public function test_only_the_receiver_gives_back(): void
    {
        $this->expectException(WalletException::class);
        app(PixRefundService::class)->refund($this->walletOf($this->marina), $this->payment, 100, 'x', $this->confirmation());
    }

    public function test_a_refund_neither_uses_nor_restores_limits(): void
    {
        $this->travelTo('2026-12-23 23:00:00');
        config(['pix.limits.night' => 0, 'pix.limits.day' => 0]);
        $this->refund(50000, 'a');

        $this->assertDatabaseCount('pix_limit_usages', 1);
        $this->assertDatabaseHas('pix_limit_usages', ['wallet_id' => $this->walletOf($this->marina)->id, 'used_cents' => 50000]);
    }

    public function test_a_pix_from_the_other_bank_goes_back_through_settlement(): void
    {
        $payer = app(PixDirectoryService::class)->external(self::EXTERNAL_KEY);
        $this->payment = app(PixPaymentService::class)->receive($this->walletOf($this->bruno), $payer, 5000, 'chegou');
        $this->refund(5000, 'a');

        $this->assertSame(60000, $this->cents($this->bruno));
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    private function refund(int $cents, string $key): PixRefund
    {
        return app(PixRefundService::class)->refund($this->walletOf($this->bruno), $this->payment, $cents, $key, $this->confirmation());
    }

    private function assertRefused(int $cents, string $key, string $message): void
    {
        try {
            $this->refund($cents, $key);
        } catch (WalletException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail("Era para recusar com: {$message}");
    }
}

<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixLimitPeriod;
use App\Models\PixKeyRegistration;
use App\Models\PixPayment;
use App\Models\PixRefund;
use App\Models\User;
use App\Services\Bank\RecentConfirmation;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixLimitService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\WithHolders;
use Tests\Corrida\Scenarios\Pix\RefundPix;
use Tests\Corrida\Scenarios\Pix\RegisterKey;
use Tests\Corrida\Scenarios\Pix\SendPix;

final class PixTest extends RaceTestCase
{
    use WithHolders;

    private const int PROCESSES = 40;

    public function test_forty_pix_of_a_hundred_with_a_limit_of_five_hundred_pass_five(): void
    {
        [$marina, $bruno, $key] = $this->pair(1_000_000);
        $this->limitTo($marina, 50000);

        $outcomes = $this->outcomes($this->race(SendPix::class, self::PROCESSES, [
            'wallet_id' => $this->walletOf($marina)->id,
            'key' => $key,
            'cents' => 10000,
            'keys' => $this->operationKeys(self::PROCESSES),
        ]));

        $this->assertEquals(['feito' => 5, 'sem limite' => self::PROCESSES - 5], $outcomes);
        $this->assertSame([950000, 50000], [$this->cents($marina), $this->cents($bruno)]);
        $this->assertSame(5, PixPayment::query()->distinct()->count('end_to_end_id'));
        $this->assertSame(50000, (int) DB::table('pix_limit_usages')->sum('used_cents'));
        $this->assertLedgerCloses();
    }

    public function test_the_same_pix_in_forty_processes_is_one_and_uses_the_limit_once(): void
    {
        [$marina, $bruno, $key] = $this->pair(50000);

        $results = $this->race(SendPix::class, self::PROCESSES, [
            'wallet_id' => $this->walletOf($marina)->id,
            'key' => $key,
            'cents' => 10000,
            'keys' => array_fill(0, self::PROCESSES, 'mesma'),
        ]);

        $this->assertCount(1, array_unique(array_column($results, 'payment_id')));
        $this->assertSame([40000, 10000], [$this->cents($marina), $this->cents($bruno)]);
        $this->assertSame(10000, (int) DB::table('pix_limit_usages')->sum('used_cents'));
        $this->assertLedgerCloses();
    }

    public function test_twenty_refunds_never_pass_the_amount_of_the_pix(): void
    {
        $payment = $this->received(10000);

        $outcomes = $this->outcomes($this->race(RefundPix::class, 20, ['payment_id' => $payment->id, 'cents' => 1500, 'keys' => $this->operationKeys(20)]));

        // Quem recebeu tem saldo de sobra: só o valor do Pix segura a soma das devoluções.
        $this->assertEquals(['feita' => 6, 'passa do valor' => 14], $outcomes);
        $this->assertSame([9000, 9000], [$payment->refresh()->refunded_cents, (int) PixRefund::query()->sum('amount_cents')]);
        $this->assertLedgerCloses();
    }

    public function test_the_same_refund_in_twenty_processes_counts_once(): void
    {
        $payment = $this->received(10000);

        $results = $this->race(RefundPix::class, 20, ['payment_id' => $payment->id, 'cents' => 4000, 'keys' => array_fill(0, 20, 'mesma')]);

        $this->assertCount(1, array_unique(array_column($results, 'refund_id')));
        $this->assertSame([4000, 1], [$payment->refresh()->refunded_cents, PixRefund::query()->count()]);
        $this->assertLedgerCloses();
    }

    public function test_a_key_disputed_by_twenty_accounts_has_one_owner(): void
    {
        $walletIds = [];

        // O mesmo celular escrito de vinte jeitos: a coluna do cadastro deixa, a chave não.
        for ($index = 0; $index < 20; $index++) {
            $phone = '';

            foreach (['11', '977', '77', '00', '01'] as $position => $digits) {
                $phone .= $digits.(($index >> $position) & 1 ? '-' : '');
            }

            $user = $this->holderWithAccount("Titular {$index}");
            $user->update(['phone' => $phone]);
            $walletIds[] = $this->walletOf($user)->id;
        }

        $outcomes = $this->outcomes($this->race(RegisterKey::class, 20, ['wallet_ids' => $walletIds, 'type' => PixKeyType::Phone->value]));

        $this->assertEquals(['cadastrada' => 1, 'de outra conta' => 19], $outcomes);
        $this->assertSame('+5511977770001', PixKeyRegistration::query()->sole()->key);
    }

    public function test_twenty_new_keys_at_once_stop_at_the_maximum(): void
    {
        $walletId = $this->walletOf($this->holderWithAccount())->id;

        $outcomes = $this->outcomes($this->race(RegisterKey::class, 20, ['wallet_ids' => array_fill(0, 20, $walletId), 'type' => PixKeyType::Random->value]));

        $this->assertEquals(['cadastrada' => 5, 'recusada' => 15], $outcomes);
        $this->assertSame(5, PixKeyRegistration::query()->count());
    }

    /**
     * @return array{User, User, string}
     */
    private function pair(int $cents): array
    {
        $marina = $this->holderWithAccount('Marina Costa', $cents);
        $bruno = $this->holderWithAccount('Bruno Dias');

        return [$marina, $bruno, app(PixKeyService::class)->register($this->walletOf($bruno), PixKeyType::Random)->key];
    }

    private function received(int $cents): PixPayment
    {
        [$marina, $bruno, $key] = $this->pair(100000);
        $this->race(SendPix::class, 1, ['wallet_id' => $this->walletOf($marina)->id, 'key' => $key, 'cents' => $cents, 'keys' => ['original']]);
        $this->race(SendPix::class, 1, ['wallet_id' => $this->walletOf($marina)->id, 'key' => $key, 'cents' => 50000, 'keys' => ['sobra']]);

        return PixPayment::query()->where('receiver_wallet_id', $this->walletOf($bruno)->id)->where('amount_cents', $cents)->sole();
    }

    /** De dia e à noite, para o teste dar o mesmo resultado a qualquer hora. */
    private function limitTo(User $user, int $cents): void
    {
        $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('Confirmação vencida.');

        foreach ([PixLimitPeriod::Day, PixLimitPeriod::Night] as $period) {
            app(PixLimitService::class)->change($this->walletOf($user), $period, $cents, $confirmation);
        }
    }

    /**
     * @return list<string>
     */
    private function operationKeys(int $count): array
    {
        return array_map(fn (int $index): string => "op-{$index}", range(0, $count - 1));
    }
}

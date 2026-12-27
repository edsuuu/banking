<?php

declare(strict_types=1);

namespace Tests\Feature\Fraud;

use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\BlockType;
use App\Domain\Cards\DeclineReason;
use App\Domain\Cards\PurchaseStatus;
use App\Domain\Fraud\FraudOperation;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixLimitPeriod;
use App\Exceptions\Blocks\AccountBlockedException;
use App\Exceptions\Fraud\OperationDeniedException;
use App\Exceptions\Fraud\OperationHeldException;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Exceptions\Wallet\WalletException;
use App\Models\AuditEvent;
use App\Models\FraudReview;
use App\Models\LedgerTransaction;
use App\Models\PixKeyRegistration;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardService;
use App\Services\Pix\PixLimitService;
use App\Services\Wallet\WalletService;
use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\ReadsLogs;

final class FraudScreeningTest extends FraudTestCase
{
    use ReadsLogs;

    /**
     * Cada regra no limiar exato, medida no banco: a primeira ação dispara, a segunda não.
     */
    #[DataProvider('measurements')]
    public function test_each_rule_is_measured_from_what_the_bank_recorded(string $rule, Closure $fires, Closure $doesNot): void
    {
        $fires->call($this);
        $this->assertArrayHasKey($rule, $this->lastHits());

        $this->refreshApplicationState();
        $doesNot->call($this);
        $this->assertArrayNotHasKey($rule, $this->lastHits());
    }

    /**
     * @return array<string, array{string, Closure, Closure}>
     */
    public static function measurements(): array
    {
        $changedPassword = fn (string $ago): Closure => function () use ($ago): void {
            $this->travelTo($ago);
            app(AuditTrail::class)->record(AuditAction::PasswordChanged, $this->marina, $this->marina);
            $this->travelTo('2026-12-23 14:00:00');
            $this->attempt(100);
        };
        $outflows = fn (int $before, string $at = '2026-12-23 13:50:00'): Closure => function () use ($before, $at): void {
            $this->travelTo($at);
            $this->unscreened(fn () => array_map(fn (int $index) => $this->transfer(100, "antes-{$index}"), range(1, $before)));
            $this->travelTo('2026-12-23 14:00:00');
            $this->attempt(100);
        };
        $average = fn (int $cents, string $since = '2026-11-23 14:00:00'): Closure => function () use ($cents, $since): void {
            $this->travelTo($since);
            $this->unscreened(fn () => $this->transfer(60000, 'antes'));
            $this->travelTo('2026-12-23 14:00:00');
            $this->attempt($cents);
        };

        return [
            'valor acima de 3 vezes a média' => ['unusual_amount', $average(180001), $average(180000)],
            'a média esquece o que tem mais de 30 dias' => ['unusual_amount', $average(180001), $average(200000, '2026-11-22 14:00:00')],
            'quinta saída em 10 minutos' => ['velocity', $outflows(4), $outflows(3)],
            'saída de mais de 10 minutos não conta' => ['velocity', $outflows(4), $outflows(4, '2026-12-23 13:49:59')],
            'décima saída em 10 minutos' => ['velocity_burst', $outflows(9), $outflows(8)],
            'primeira transferência para a conta' => ['new_destination', fn () => $this->attempt(100), $outflows(1)],
            'primeiro Pix para a chave de outro banco' => ['new_destination', fn () => $this->attemptPix(), function (): void {
                $this->unscreened(fn () => $this->attemptPix('antes'));
                $this->attemptPix();
            }],
            'às 20h' => ['night', function (): void {
                $this->travelTo('2026-12-23 20:00:00');
                $this->attempt(100);
            }, function (): void {
                $this->travelTo('2026-12-23 19:59:59');
                $this->attempt(100);
            }],
            'até antes das 6h' => ['night', function (): void {
                $this->travelTo('2026-12-23 05:59:59');
                $this->attempt(100);
            }, function (): void {
                $this->travelTo('2026-12-23 06:00:00');
                $this->attempt(100);
            }],
            'senha trocada há 24 horas' => ['recent_credential_change', $changedPassword('2026-12-22 14:00:00'), $changedPassword('2026-12-22 13:59:59')],
        ];
    }

    public function test_a_password_changed_by_someone_else_does_not_count(): void
    {
        app(AuditTrail::class)->record(AuditAction::PasswordChanged, $this->bruno, $this->bruno);
        $this->attempt(100);

        $this->assertArrayNotHasKey('recent_credential_change', $this->lastHits());
    }

    #[DataProvider('operations')]
    public function test_a_held_operation_sets_the_money_aside_and_does_not_send_it(FraudOperation $operation, Closure $send): void
    {
        $total = $this->balances($this->marina)[2];
        $exception = $this->thrownBy(fn () => $send->call($this, 'pedido-1'));

        $this->assertInstanceOf(OperationHeldException::class, $exception);
        $this->assertSame('Seguramos esta operação para conferência. Você tem resposta até 24/12/2026. O valor está separado na sua conta e não some.', $exception->getMessage());
        $this->assertSame([250000, 250000, $total], $this->balances($this->marina));
        $this->assertSame(10000, $this->cents($this->bruno));
        $this->assertSame(0, LedgerTransaction::query()->whereIn('kind', ['transfer', 'pix'])->count());

        $review = FraudReview::query()->sole();
        $this->assertSame([$operation, ReviewStatus::Pending, 60, 250000], [$review->operation, $review->status, $review->score, $review->amount_cents]);
        $this->assertSame(['unusual_amount', 'new_destination'], array_keys($review->hits));

        $event = AuditEvent::query()->where('event', AuditAction::FraudHeld)->sole();
        $this->assertSame(['system', $review->wallet_id, "{\"moved_cents\":250000,\"operation\":\"{$operation->value}\",\"rules\":\"unusual_amount, new_destination\",\"score\":60}"], [$event->actor_type, $event->wallet_id, $event->after]);
        $this->assertBankInvariants();
    }

    #[DataProvider('operations')]
    public function test_the_same_request_gets_the_same_answer_and_one_hold(FraudOperation $operation, Closure $send): void
    {
        $first = $this->thrownBy(fn () => $send->call($this, 'pedido-1'));
        $everything = $this->snapshot();
        $this->travel(5)->minutes();

        $second = $this->thrownBy(fn () => $send->call($this, 'pedido-1'));

        $this->assertSame([$first::class, $first->getMessage()], [$second::class, $second->getMessage()]);
        $this->assertSame($everything, $this->snapshot());
    }

    /**
     * @return array<string, array{FraudOperation, Closure}>
     */
    public static function operations(): array
    {
        return [
            'transferência' => [FraudOperation::Transfer, fn (string $key) => $this->transfer(250000, $key)],
            'Pix' => [FraudOperation::Pix, fn (string $key) => $this->send(PixKey::fromStored(self::EXTERNAL_KEY), 250000, $key)],
        ];
    }

    public function test_the_same_key_with_another_amount_is_refused(): void
    {
        $this->heldTransfer();

        $this->expectException(IdempotencyConflictException::class);
        $this->transfer(250001);
    }

    /**
     * Sem isto, dois pedidos sem chave virariam uma análise só.
     */
    #[TestWith([''])]
    #[TestWith([' '])]
    public function test_an_empty_key_is_refused_before_the_screening(string $key): void
    {
        $before = $this->snapshot();

        try {
            $this->transfer(250000, $key);
            $this->fail('A chave vazia deveria ser recusada.');
        } catch (InvalidArgumentException) {
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function test_a_pix_whose_key_changed_hands_while_it_waited_still_answers_that_it_is_held(): void
    {
        $key = $this->keyOf($this->bruno);
        $this->thrownBy(fn () => $this->send($key, 250000));
        PixKeyRegistration::query()->delete();
        $everything = $this->snapshot();

        $exception = $this->thrownBy(fn () => $this->send($key, 250000));

        $this->assertInstanceOf(OperationHeldException::class, $exception);
        $this->assertSame($everything, $this->snapshot());
    }

    public function test_a_denied_operation_leaves_the_review_and_the_event_and_no_entry(): void
    {
        $this->captureLogs();
        app(AuditTrail::class)->record(AuditAction::PasswordChanged, $this->marina, $this->marina);
        $entries = LedgerTransaction::query()->count();

        $exception = $this->thrownBy(fn () => $this->transfer(250000));

        $this->assertInstanceOf(OperationDeniedException::class, $exception);
        $this->assertSame('Não foi possível concluir esta operação.', $exception->getMessage());
        $this->assertSame([500000, 0, 500000], $this->balances($this->marina));
        $this->assertSame($entries, LedgerTransaction::query()->count());

        $review = FraudReview::query()->sole();
        $this->assertSame([ReviewStatus::Denied, 110, null, null], [$review->status, $review->score, $review->wallet_hold_id, $review->expires_on]);
        $this->assertSame(1, AuditEvent::query()->where('event', AuditAction::FraudDenied)->where('subject_id', $review->id)->count());

        $line = $this->logged('fraud')[0];
        $this->assertSame(['WARNING', '[WARN] operação recusada pela triagem'], [$line['level_name'], $line['message']]);
        $this->assertSame([
            'fraud_review_id' => $review->id,
            'wallet_id' => $review->wallet_id,
            'operation' => 'transfer',
            'amount_cents' => 250000,
            'score' => 110,
            'rules' => ['unusual_amount', 'new_destination', 'recent_credential_change'],
        ], $line['context']);

        $everything = $this->snapshot();
        $this->assertInstanceOf(OperationDeniedException::class, $this->thrownBy(fn () => $this->transfer(250000)));
        $this->assertSame($everything, $this->snapshot());
        $this->assertBankInvariants();
    }

    public function test_held_operations_count_for_the_next_ones(): void
    {
        config(['fraud.points.new_destination' => 60]);
        array_map(fn (int $index) => $this->attempt(100, "pedido-{$index}"), range(1, 4));
        $this->attempt(100, 'pedido-5');

        $review = FraudReview::query()->latest('id')->firstOrFail();
        $this->assertSame([ReviewStatus::Denied, '5 saídas em 10 minutos'], [$review->status, $review->hits['velocity']]);
    }

    public function test_what_the_bank_would_refuse_anyway_is_not_reviewed(): void
    {
        $this->assertInstanceOf(InsufficientBalanceException::class, $this->thrownBy(fn () => $this->transfer(500001)));

        $this->block($this->marina, BlockType::Outbound);
        $this->assertInstanceOf(AccountBlockedException::class, $this->thrownBy(fn () => $this->transfer(250000)));
        $this->assertSame(0, FraudReview::query()->count());
    }

    public function test_the_pix_limit_is_spent_when_the_operation_is_held(): void
    {
        $this->thrownBy(fn () => $this->send($this->keyOf($this->bruno), 250000));

        $this->assertSame(250000, app(PixLimitService::class)->remaining($this->walletOf($this->marina), PixLimitPeriod::Day));

        app(WalletService::class)->deposit($this->walletOf($this->marina), 500000, 'salario');
        $exception = $this->thrownBy(fn () => $this->send(PixKey::fromStored(self::EXTERNAL_KEY), 250001, 'pix-2'));
        $this->assertStringContainsString('Passa do seu limite', $exception->getMessage());
        $this->assertSame(1, FraudReview::query()->count());
    }

    /**
     * A loja espera a resposta na hora: o que seria segurado vira recusa, sem prender o limite.
     */
    public function test_a_suspicious_card_purchase_is_declined_without_taking_the_limit(): void
    {
        $card = app(CardService::class)->order($this->walletOf($this->marina), $this->marina);
        app(AuditTrail::class)->record(AuditAction::PasswordChanged, $this->marina, $this->marina);
        $purchase = fn () => app(CardPurchaseService::class)->authorize($card, 'Loja de Móveis', 250000, 3, 'compra-1');

        $declined = $purchase();

        $this->assertSame([PurchaseStatus::Declined, DeclineReason::NotAuthorized, 0], [$declined->status, $declined->decline_reason, $card->refresh()->used_cents]);
        $review = FraudReview::query()->sole();
        $this->assertSame([FraudOperation::CardPurchase, ReviewStatus::Denied, 90], [$review->operation, $review->status, $review->score]);
        $this->assertTrue($declined->is($purchase()));
        $this->assertSame(1, FraudReview::query()->count());
        $this->assertBankInvariants();
    }

    public function test_purchases_enter_the_habit_and_the_velocity(): void
    {
        $card = app(CardService::class)->order($this->walletOf($this->marina), $this->marina);
        array_map(fn (int $index) => app(CardPurchaseService::class)->authorize($card, 'Padaria', 1000, 1, "compra-{$index}"), range(1, 4));
        $this->attempt(150001);

        $this->assertSame(['unusual_amount', 'velocity', 'new_destination'], array_keys($this->lastHits()));
    }

    public function test_the_switch_turns_the_screening_off(): void
    {
        config(['fraud.screening' => false]);
        $this->transfer(250000);

        $this->assertSame([260000, 0], [$this->cents($this->bruno), FraudReview::query()->count()]);
    }

    /**
     * Sem pontos que segurem, a análise não é gravada; a linha do log conta o que disparou.
     *
     * @return array<string, mixed>
     */
    private function lastHits(): array
    {
        $rules = collect($this->logged('fraud'))->last()['context']['rules'] ?? [];

        return array_flip($rules);
    }

    private function attempt(int $cents, string $key = 'pedido-1', ?User $to = null): void
    {
        $this->captureLogs();
        $this->thrownBy(fn () => $this->transfer($cents, $key, $to));
    }

    private function attemptPix(string $key = 'pix-1'): void
    {
        $this->captureLogs();
        $this->thrownBy(fn () => $this->send(PixKey::fromStored(self::EXTERNAL_KEY), 100, $key));
    }

    private function thrownBy(Closure $action): ?WalletException
    {
        try {
            $action();
        } catch (WalletException $exception) {
            return $exception;
        }

        return null;
    }

    private function unscreened(Closure $action): void
    {
        config(['fraud.screening' => false]);
        $action();
        config(['fraud.screening' => true]);
    }

    private function refreshApplicationState(): void
    {
        $this->travelTo('2026-12-23 14:00:00');
        $this->marina = $this->holderWithAccount('Marina Souza', 500000);
        $this->bruno = $this->holderWithAccount('Bruno Souza', 10000);
    }
}

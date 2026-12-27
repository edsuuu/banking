<?php

declare(strict_types=1);

namespace Tests\Feature\Fraud;

use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\BlockType;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixLimitPeriod;
use App\Exceptions\Fraud\OperationDeniedException;
use App\Exceptions\Fraud\OperationHeldException;
use App\Exceptions\Wallet\WalletException;
use App\Models\AuditEvent;
use App\Models\FraudReview;
use App\Models\LedgerTransaction;
use App\Models\PixKeyRegistration;
use App\Models\PixPayment;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Fraud\FraudReviewService;
use App\Services\Pix\PixLimitService;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

final class FraudReviewServiceTest extends FraudTestCase
{
    protected function assertPostConditions(): void
    {
        $this->assertBankInvariants();
    }

    public function test_an_approved_transfer_leaves_with_the_key_of_the_request(): void
    {
        $review = $this->heldTransfer();
        $operator = $this->operator();
        $this->approve($review, $operator);

        $transaction = LedgerTransaction::query()->where('kind', 'transfer')->sole();
        $this->assertSame([ReviewStatus::Approved, $transaction->id, $operator->id, self::NOTE], [$review->status, $review->result_transaction_id, $review->decided_by, $review->decision_note]);
        $this->assertSame("transfer:{$review->wallet_id}:pedido-1", $transaction->idempotency_key);
        $this->assertSame([[250000, 0, 250000], 260000], [$this->balances($this->marina), $this->cents($this->bruno)]);

        $event = AuditEvent::query()->where('event', AuditAction::FraudApproved)->sole();
        $this->assertSame([$operator->id, self::NOTE, '{"status":"pending"}', '{"moved_cents":250000,"status":"approved"}'], [$event->actor_id, $event->reason, $event->before, $event->after]);

        $everything = $this->snapshot();
        $this->transfer(250000);
        $this->assertSame($everything, $this->snapshot(), 'o pedido reenviado depois da aprovação devolve a transferência que já saiu');
    }

    #[DataProvider('pixDestinations')]
    public function test_an_approved_pix_is_the_pix_that_was_asked_for(Closure $destination): void
    {
        $limits = app(PixLimitService::class);
        $key = $destination->call($this);
        $review = $this->heldPix($key, description: 'Aluguel');
        $remaining = $limits->remaining($this->walletOf($this->marina), PixLimitPeriod::Day);
        $this->approve($review);

        $payment = PixPayment::query()->sole();
        $this->assertSame([$review->result_transaction_id, $key->value, 'Aluguel', 210000], [$payment->ledger_transaction_id, $payment->key, $payment->description, $payment->amount_cents]);
        $this->assertSame([500000 - 210000, $remaining], [$remaining, $limits->remaining($this->walletOf($this->marina), PixLimitPeriod::Day)], 'o limite só é gasto uma vez');
        $this->assertTrue($payment->is($this->send($key, 210000, description: 'Aluguel')));
        $this->assertSame([290000, 0, 290000], $this->balances($this->marina));
    }

    /**
     * @return array<string, array{Closure}>
     */
    public static function pixDestinations(): array
    {
        return [
            'chave deste banco' => [fn (): PixKey => $this->keyOf($this->bruno)],
            'chave de outro banco' => [fn (): PixKey => PixKey::fromStored(self::EXTERNAL_KEY)],
        ];
    }

    /**
     * A resposta se perdeu, o operador aprovou e a chave de destino saiu do cadastro. Dizer que o valor voltou convidaria
     * a pagar de novo.
     */
    public function test_the_same_request_after_the_approval_returns_the_pix_even_without_the_key(): void
    {
        $key = $this->keyOf($this->bruno);

        $this->assertThrows(fn () => $this->send($key, 250000), OperationHeldException::class);
        $this->approve(FraudReview::query()->sole());
        $payment = PixPayment::query()->sole();
        PixKeyRegistration::query()->delete();

        $this->assertSame($payment->id, $this->send($key, 250000)->id);
        $this->assertSame([250000, 1], [$this->cents($this->marina), PixPayment::query()->count()]);
    }

    public function test_a_rejected_operation_gives_the_money_back_and_the_request_never_leaves(): void
    {
        $review = $this->heldTransfer();
        $this->reject($review);

        $this->assertSame([ReviewStatus::Rejected, [500000, 0, 500000], 10000], [$review->status, $this->balances($this->marina), $this->cents($this->bruno)]);

        try {
            $this->transfer(250000);
            $this->fail('O pedido rejeitado não pode sair.');
        } catch (OperationDeniedException $exception) {
            $this->assertStringContainsString('voltou para o seu saldo', $exception->getMessage());
        }

        $this->assertSame(0, LedgerTransaction::query()->where('kind', 'transfer')->count());
    }

    #[TestWith(['approve'])]
    #[TestWith(['reject'])]
    public function test_a_case_is_decided_only_once(string $decision): void
    {
        $review = $this->heldTransfer();
        $sameCase = FraudReview::query()->findOrFail($review->id);
        $operator = $this->operator();
        $this->{$decision}($review);
        $everything = $this->snapshot();

        $this->assertRefused('já foi decidido', fn () => $this->approve($sameCase, $operator));
        $this->assertRefused('já foi decidido', fn () => $this->reject($sameCase, $operator));
        $this->assertRefused('já foi decidido', fn () => app(FraudReviewService::class)->expire($sameCase));
        $this->assertSame($everything, $this->snapshot());
    }

    #[DataProvider('impossibleApprovals')]
    public function test_an_approval_that_no_longer_fits_changes_nothing(string $message, Closure $change): void
    {
        $review = $this->heldPix($this->keyOf($this->bruno));
        $operator = $change->call($this) ?? $this->operator('Otto Operador');
        $everything = $this->snapshot();

        $this->assertRefused($message, fn () => $this->approve($review, $operator));
        $this->assertSame($everything, $this->snapshot());
    }

    /**
     * @return array<string, array{string, Closure}>
     */
    public static function impossibleApprovals(): array
    {
        return [
            'conta com bloqueio total' => ['conta está bloqueada', function (): void {
                $this->block($this->marina, BlockType::Total);
            }],
            'conta sem saída' => ['conta está bloqueada', function (): void {
                $this->block($this->marina, BlockType::Outbound);
            }],
            'a chave saiu do ar' => ['chave Pix de destino mudou', function (): void {
                PixKeyRegistration::query()->delete();
            }],
            'a chave foi para outra conta' => ['chave Pix de destino mudou', function (): void {
                PixKeyRegistration::query()->update(['wallet_id' => $this->walletOf($this->holderWithAccount('Carla Nunes'))->id]);
            }],
            'o operador é dono da conta' => ['própria conta', fn (): User => $this->marina],
            'o operador é quem recebe' => ['própria conta', fn (): User => $this->bruno],
        ];
    }

    public function test_a_transfer_to_a_closed_account_can_only_be_rejected(): void
    {
        $review = $this->heldTransfer();
        Wallet::query()->whereKey($this->walletOf($this->bruno)->id)->update(['opened_at' => null]);

        $this->assertRefused('não existe mais', fn () => $this->approve($review));
        $this->reject($review->refresh());

        $this->assertSame([500000, 0, 500000], $this->balances($this->marina));
    }

    public function test_a_blocked_account_gets_the_money_back_and_the_amount_block_takes_its_part_first(): void
    {
        $review = $this->heldTransfer();
        $this->block($this->marina, BlockType::Total);
        $this->block($this->marina, BlockType::Amount, 300000);
        $this->assertSame([0, 500000, 500000], $this->balances($this->marina));

        $this->reject($review);

        $this->assertSame([200000, 300000, 500000], $this->balances($this->marina));
    }

    public function test_a_decision_without_a_reason_is_refused(): void
    {
        $review = $this->heldTransfer();

        foreach (['approve', 'reject'] as $decision) {
            $this->assertRefused('10 a 500', fn () => app(FraudReviewService::class)->{$decision}($review, '   curto    ', $this->operator(), $this->justConfirmed()));
        }
    }

    /**
     * Segurada em 23/12 com resposta até 24/12: o dia 24 inteiro ainda vale, e quem abre o dia 25 já encontra devolvida.
     */
    public function test_without_an_answer_in_one_day_the_routine_rejects_and_never_approves(): void
    {
        DB::table('bank_settings')->update(['last_run_date' => '2026-12-23']);
        $review = $this->heldTransfer();
        $this->assertSame('2026-12-24', $review->expires_on?->toDateString());

        $this->travelTo('2026-12-24 08:00:00');
        $this->artisan('bank:run-day')->assertExitCode(0);
        $this->assertSame(ReviewStatus::Pending, $review->refresh()->status);

        $this->travelTo('2026-12-25 08:00:00');
        $this->artisan('bank:run-day')->assertExitCode(0);
        $this->assertSame([ReviewStatus::Expired, null, 'prazo vencido'], [$review->refresh()->status, $review->decided_by, $review->decision_note]);
        $this->assertSame([[500000, 0, 500000], 10000], [$this->balances($this->marina), $this->cents($this->bruno)]);

        $event = AuditEvent::query()->where('event', AuditAction::FraudExpired)->sole();
        $this->assertSame(['system', 'prazo vencido'], [$event->actor_type, $event->reason]);

        $everything = $this->snapshot();
        $this->artisan('bank:run-day')->assertExitCode(0);
        $this->assertSame($everything, $this->snapshot());
    }

    private function heldPix(PixKey $key, string $operationKey = 'pix-1', ?string $description = null): FraudReview
    {
        try {
            $this->send($key, 210000, $operationKey, $description);
            $this->fail('O Pix deveria ficar em conferência.');
        } catch (OperationHeldException) {
            return FraudReview::query()->latest('id')->firstOrFail();
        }
    }

    private function assertRefused(string $message, Closure $action): void
    {
        try {
            $action();
            $this->fail('A decisão deveria ser recusada.');
        } catch (WalletException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}

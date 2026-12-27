<?php

declare(strict_types=1);

namespace Tests\Feature\Pix;

use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\BlockStatus;
use App\Domain\Blocks\BlockType;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Pix\MedSituation;
use App\Domain\Pix\MedStatus;
use App\Domain\Pix\PixKey;
use App\Exceptions\Fraud\OperationDeniedException;
use App\Exceptions\Fraud\OperationHeldException;
use App\Exceptions\Wallet\WalletException;
use App\Models\AuditEvent;
use App\Models\FraudReview;
use App\Models\LedgerTransaction;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Models\User;
use App\Services\Fraud\FraudReviewService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixMedService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
use App\Services\Wallet\WalletService;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithDatabaseSnapshot;
use Tests\Concerns\WithOperators;

/**
 * Marina pagou R$ 500,00 a Bruno, que abriu a conta com R$ 100,00. Depois Bruno gastou até sobrarem R$ 200,00.
 */
final class PixMedServiceTest extends PixTestCase
{
    use WithBankInvariants;
    use WithDatabaseSnapshot;
    use WithOperators;

    private PixPayment $payment;

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('bank_settings')->update(['last_run_date' => '2026-12-23']);
        $this->shop = $this->holderWithAccount('Loja da Esquina');
        $this->payment = $this->send($this->keyOf($this->bruno), 50000);
        $this->spend(40000);
    }

    protected function assertPostConditions(): void
    {
        $this->assertBankInvariants();
    }

    public function test_opening_a_case_holds_what_the_receiver_has(): void
    {
        $case = $this->contest('Um falso atendente me ligou');

        $this->assertMatchesRegularExpression('/^MED-261223-[A-Z]{6}$/', $case->protocol);
        $this->assertSame([MedStatus::Analysing, 50000, '2026-12-30'], [$case->status, $case->requested_cents, $case->analysis_due_on->toDateString()]);
        $this->assertSame([0, 20000], [$this->cents($this->bruno), $this->cents($this->bruno, 'held')]);
        $this->assertSame([BlockType::Amount, 30000, 'contestação de um Pix que você recebeu'], [$case->block?->type, $case->block?->pending_cents, $case->block?->publicReason()]);

        $event = AuditEvent::query()->where('event', AuditAction::MedOpened)->sole();
        $this->assertSame([$this->marina->id, $case->payer_wallet_id, null, "{\"held_cents\":20000,\"pix_payment_id\":{$this->payment->id},\"requested_cents\":50000}"], [$event->actor_id, $event->wallet_id, $event->reason, $event->after]);
    }

    public function test_an_accepted_case_gives_back_what_was_held_even_what_came_later(): void
    {
        $case = $this->contest();
        $this->deposit(15000);
        $operator = $this->operator();
        $this->accept($case, $operator);

        $this->assertSame([MedStatus::PartiallyRefunded, 35000, $operator->id], [$case->status, $case->refunded_cents, $case->decided_by]);
        $this->assertSame([0, 0, 485000], [$this->cents($this->bruno), $this->cents($this->bruno, 'held'), $this->cents($this->marina)]);
        $this->assertSame(BlockStatus::Released, $case->block?->refresh()->status);

        $refund = $this->payment->refunds()->sole();
        $transaction = LedgerTransaction::query()->where('kind', 'pix_refund')->sole();
        $this->assertSame([$case->pix_refund_id, 35000, $transaction->id, $this->payment->ledger_transaction_id], [$refund->id, $refund->amount_cents, $refund->ledger_transaction_id, $transaction->reverses_id]);
        $this->assertSame(35000, $this->payment->refresh()->refunded_cents);

        $event = AuditEvent::query()->where('event', AuditAction::MedDecided)->sole();
        $this->assertSame([$operator->id, self::NOTE, '{"held_cents":35000,"status":"analysing"}', '{"refunded_cents":35000,"status":"partially_refunded"}'], [$event->actor_id, $event->reason, $event->before, $event->after]);
    }

    public function test_a_receiver_with_enough_balance_gives_everything_back(): void
    {
        $this->deposit(60000);
        $case = $this->contest();
        $this->accept($case);

        $this->assertSame([MedStatus::Refunded, 50000, 500000, 30000], [$case->status, $case->refunded_cents, $this->cents($this->marina), $this->cents($this->bruno)]);
    }

    public function test_only_what_was_not_refunded_yet_can_be_contested(): void
    {
        $this->refund(5000);
        $case = $this->contest();
        $this->deposit(100000);
        $this->accept($case);

        $this->assertSame([45000, MedStatus::Refunded, 50000], [$case->requested_cents, $case->status, $this->payment->refresh()->refunded_cents]);
    }

    public function test_an_empty_account_ends_without_balance_and_without_an_entry(): void
    {
        $this->spend(20000);
        $case = $this->contest();
        $posted = LedgerTransaction::query()->count();
        $this->accept($case);

        $this->assertSame([MedStatus::NoBalance, 0, null, $posted], [$case->status, $case->refunded_cents, $case->pix_refund_id, LedgerTransaction::query()->count()]);
    }

    public function test_a_rejected_case_only_gives_the_money_back_to_the_receiver(): void
    {
        $case = $this->contest();
        app(PixMedService::class)->reject($case, self::NOTE, $this->operator(), $this->justConfirmed());

        $this->assertSame([MedStatus::Rejected, 20000, 0, 450000], [$case->status, $this->cents($this->bruno), $this->cents($this->bruno, 'held'), $this->cents($this->marina)]);
        $this->assertSame([0, null], [$this->payment->refresh()->refunded_cents, $case->pix_refund_id]);
        $this->assertRefused("no protocolo {$case->protocol}", fn () => $this->contest());
    }

    public function test_who_paid_can_give_up_and_the_money_is_free_at_once(): void
    {
        $case = $this->contest();
        $this->assertRefused('Só quem contestou', fn () => app(PixMedService::class)->cancel($this->walletOf($this->bruno), $case, $this->bruno));

        app(PixMedService::class)->cancel($this->walletOf($this->marina), $case, $this->marina);

        $this->assertSame([MedStatus::Cancelled, 20000], [$case->status, $this->cents($this->bruno)]);
        $this->assertSame(1, AuditEvent::query()->where('event', AuditAction::MedCancelled)->where('actor_id', $this->marina->id)->count());
    }

    public function test_seven_days_without_a_decision_free_the_money(): void
    {
        $case = $this->contest();

        $this->travelTo('2026-12-30 09:00:00');
        $this->artisan('bank:run-day')->assertExitCode(0);
        $this->assertSame([MedStatus::Analysing, 0], [$case->refresh()->status, $this->cents($this->bruno)]);

        $this->travelTo('2026-12-31 09:00:00');
        $this->artisan('bank:run-day')->assertExitCode(0);
        $this->assertSame([MedStatus::Expired, 'prazo vencido', 20000], [$case->refresh()->status, $case->decision_note, $this->cents($this->bruno)]);
        $this->assertSame('system', AuditEvent::query()->where('event', AuditAction::MedDecided)->sole()->actor_type);
    }

    public function test_the_daily_routine_holds_what_the_receiver_gets_during_the_analysis(): void
    {
        $this->contest();
        $this->deposit(100000);
        $this->travelTo('2026-12-24 09:00:00');
        $this->artisan('bank:run-day')->assertExitCode(0);

        $this->assertSame([70000, 50000], [$this->cents($this->bruno), $this->cents($this->bruno, 'held')]);
    }

    public function test_the_receiver_cannot_refund_or_spend_it_during_the_analysis(): void
    {
        $refunds = app(PixRefundService::class);
        $this->assertTrue($refunds->isOpen($this->payment));
        $this->refund(1000);
        $this->contest();
        $this->deposit(30000);
        $everything = $this->snapshot();

        $this->assertFalse($refunds->isOpen($this->payment));
        $this->assertRefused('em análise por contestação', fn () => $this->refund(2000));
        $this->assertRefused('bloqueio na conta', fn () => $this->spend(100));
        $this->refund(1000);
        $this->assertSame($everything, $this->snapshot(), 'a devolução repetida de antes do caso continua devolvendo a original');
    }

    #[DataProvider('refusals')]
    public function test_a_pix_out_of_the_rules_opens_no_case(string $message, Closure $prepare): void
    {
        [$user, $payment] = $prepare->call($this) ?? [$this->marina, $this->payment];
        $everything = $this->snapshot();

        $this->assertRefused($message, fn () => app(PixMedService::class)->open($this->walletOf($user), $payment, MedSituation::Scam, '', $user));
        $this->assertSame($everything, $this->snapshot());
    }

    /**
     * @return array<string, array{string, Closure}>
     */
    public static function refusals(): array
    {
        return [
            '81 dias' => ['passou o prazo de 80 dias', function (): void {
                $this->travelTo('2027-03-14 09:00:00');
            }],
            'já contestado' => ['já foi contestado, no protocolo MED-', function (): void {
                $this->contest();
            }],
            'devolvido inteiro' => ['já foi devolvido por inteiro', function (): void {
                $this->deposit(100000);
                $this->refund(50000);
            }],
            'de outra pessoa' => ['Só quem pagou', fn (): array => [$this->bruno, $this->payment]],
            'para outro banco' => ['outro banco', fn (): array => [$this->marina, $this->send(PixKey::fromStored(self::EXTERNAL_KEY), 100, 'fora')]],
            'recebido de outro banco' => ['Só quem pagou', fn (): array => [$this->marina, app(PixPaymentService::class)->receive(
                $this->walletOf($this->marina),
                app(PixDirectoryService::class)->external(self::EXTERNAL_KEY) ?? $this->fail('A chave de fora sumiu.'),
                100,
                'de-fora',
            )]],
        ];
    }

    public function test_the_eightieth_day_still_counts(): void
    {
        $this->travelTo('2027-03-13 23:59:00');

        $this->assertSame(MedStatus::Analysing, $this->contest()->status);
    }

    public function test_another_situation_needs_a_story_and_the_story_has_a_limit(): void
    {
        $open = fn (string $description) => app(PixMedService::class)->open($this->walletOf($this->marina), $this->payment, MedSituation::Other, $description, $this->marina);

        $this->assertRefused('Conte o que aconteceu', fn () => $open('   '));
        $this->assertRefused('até 2000 caracteres', fn () => $open(str_repeat('a', 2001)));
        $this->assertSame(str_repeat('á', 2000), $open(str_repeat('á', 2000))->description);
    }

    public function test_a_case_is_decided_once_and_never_by_who_is_in_it(): void
    {
        $case = $this->contest();
        $this->assertRefused('própria conta', fn () => $this->accept($case, $this->marina));
        $this->assertRefused('própria conta', fn () => $this->accept($case, $this->bruno));

        $sameCase = PixMedCase::query()->findOrFail($case->id);
        $operator = $this->operator();
        $this->accept($case, $operator);
        $everything = $this->snapshot();

        $this->assertRefused('já foi decidido', fn () => $this->accept($sameCase, $operator));
        $this->assertRefused('já foi decidido', fn () => app(PixMedService::class)->reject($sameCase, self::NOTE, $operator, $this->justConfirmed()));
        $this->assertRefused('já foi decidido', fn () => app(PixMedService::class)->cancel($this->walletOf($this->marina), $sameCase, $this->marina));
        $this->assertRefused('já foi decidido', fn () => app(PixMedService::class)->expire($sameCase));
        $this->assertSame($everything, $this->snapshot());
    }

    /**
     * Só o caso aceito marca o destino: aberto ou rejeitado, a pessoa ainda não foi condenada por ninguém.
     */
    public function test_after_an_accepted_case_nobody_sends_to_that_account(): void
    {
        config(['fraud.screening' => true]);
        $case = $this->contest();
        $carla = $this->holderWithAccount('Carla Nunes', 100000);
        $transfer = fn (string $key) => app(WalletService::class)->transfer($this->walletOf($carla), $this->walletOf($this->bruno), 100, $key, $this->justConfirmed());
        $transfer('antes');

        $this->accept($case);

        try {
            $transfer('depois');
            $this->fail('O envio para a conta marcada deveria ser recusado.');
        } catch (OperationDeniedException) {
            $this->assertSame(['flagged_destination'], array_keys(FraudReview::query()->sole()->hits));
        }
    }

    /**
     * O que está retido segue o destino dele. Enquanto esse destino não existe, aceitar encerraria o caso com o dinheiro
     * do golpe ainda dentro do banco.
     */
    public function test_a_case_waits_for_the_operation_in_review_of_who_received(): void
    {
        [$case, $review] = $this->contestWithAnOperationInReview();
        $operator = $this->operator();
        $this->assertSame([0, 20000, 45000], [$this->cents($this->bruno), $this->cents($this->bruno, 'held'), $case->block?->pending_cents]);
        $everything = $this->snapshot();

        $this->assertRefused('operação em conferência', fn () => $this->accept($case, $operator));
        $this->assertRefused('só pode ser rejeitada', fn () => app(FraudReviewService::class)->approve($review, self::NOTE, $operator, $this->justConfirmed()));
        $this->assertSame($everything, $this->snapshot());

        app(FraudReviewService::class)->reject($review->refresh(), self::NOTE, $operator, $this->justConfirmed());
        $this->accept($case, $operator);

        $this->assertSame([MedStatus::PartiallyRefunded, 20000, 0, 0], [$case->status, $case->refunded_cents, $this->cents($this->bruno), $this->cents($this->bruno, 'held')]);
    }

    public function test_a_case_already_complete_does_not_wait_for_the_operation_in_review(): void
    {
        $this->deposit(60000);
        [$case, $review] = $this->contestWithAnOperationInReview();
        $this->accept($case);

        $this->assertSame([MedStatus::Refunded, 50000, ReviewStatus::Pending], [$case->status, $case->refunded_cents, $review->refresh()->status]);
        $this->assertSame([15000, 15000], [$this->cents($this->bruno), $this->cents($this->bruno, 'held')]);
    }

    /**
     * @return array{PixMedCase, FraudReview}
     */
    private function contestWithAnOperationInReview(): array
    {
        config(['fraud.screening' => true, 'fraud.points.new_destination' => 60]);

        try {
            app(WalletService::class)->transfer($this->walletOf($this->bruno), $this->walletOf($this->holderWithAccount('Carla Nunes')), 15000, 'segurada', $this->justConfirmed());
            $this->fail('A transferência deveria ficar em conferência.');
        } catch (OperationHeldException) {
            return [$this->contest(), FraudReview::query()->sole()];
        }
    }

    private function contest(string $description = ''): PixMedCase
    {
        return app(PixMedService::class)->open($this->walletOf($this->marina), $this->payment, MedSituation::Scam, $description, $this->marina);
    }

    private function accept(PixMedCase $case, ?User $operator = null): void
    {
        app(PixMedService::class)->accept($case, self::NOTE, $operator ?? $this->operator(), $this->justConfirmed());
    }

    private function refund(int $cents): void
    {
        app(PixRefundService::class)->refund($this->walletOf($this->bruno), $this->payment, $cents, "devolucao-{$cents}", $this->justConfirmed());
    }

    private function deposit(int $cents): void
    {
        app(WalletService::class)->deposit($this->walletOf($this->bruno), $cents, "entrada-{$cents}");
    }

    private function spend(int $cents): void
    {
        app(WalletService::class)->transfer($this->walletOf($this->bruno), $this->walletOf($this->shop), $cents, "gasto-{$cents}", $this->justConfirmed());
    }

    private function assertRefused(string $message, Closure $action): void
    {
        try {
            $action();
            $this->fail('A ação deveria ser recusada.');
        } catch (WalletException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}

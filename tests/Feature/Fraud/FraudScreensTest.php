<?php

declare(strict_types=1);

namespace Tests\Feature\Fraud;

use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\BlockType;
use App\Domain\Fraud\ReviewStatus;
use App\Livewire\Account;
use App\Livewire\Operator;
use App\Livewire\Pix;
use App\Livewire\Transfer;
use App\Models\AuditEvent;
use App\Models\FraudReview;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Services\Audit\AuditEventPresenter;
use App\Services\Audit\AuditTrail;
use App\Services\Fraud\FraudReviewService;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

final class FraudScreensTest extends FraudTestCase
{
    private const array INTERNAL = ['pontos', 'fora do hábito', 'Destino novo', 'primeiro envio', 'triagem'];

    protected function setUp(): void
    {
        parent::setUp();

        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_the_transfer_ends_in_review_with_the_deadline_and_without_the_rule(): void
    {
        $screen = $this->reviewedTransfer('2.500,00')->call('confirm')
            ->assertHasNoErrors()->assertSet('step', 'held')->assertSet('transactionId', null)
            ->assertSee('Em conferência')->assertSee('24/12/2026')->assertSee('O valor está separado na sua conta e não some.')
            ->assertDontSee('Ver comprovante')->assertSee('Se foi entre pessoas e à noite, o limite noturno usado não volta.')->assertDontSee('limite de Pix');

        $this->assertHasNoRule($screen);
        $screen->call('startOver')->assertSet('step', 'form')->assertSet('answerBy', null);
    }

    public function test_the_pix_ends_in_review_and_warns_about_the_limit(): void
    {
        $screen = Livewire::actingAs($this->marina)->test(Pix\Index::class)
            ->set('code', self::EXTERNAL_KEY)->call('find')->set('amount', '2.500,00')->call('review')->call('confirm')
            ->assertHasNoErrors()->assertSet('step', 'held')->assertSee('24/12/2026')->assertSee('O limite de Pix usado hoje não volta.');

        $this->assertHasNoRule($screen);
    }

    public function test_a_denied_operation_says_only_that_it_could_not_be_done(): void
    {
        app(AuditTrail::class)->record(AuditAction::PasswordChanged, $this->marina, $this->marina);

        $screen = $this->reviewedTransfer('2.500,00')->call('confirm')
            ->assertSet('step', 'review')->assertHasErrors('amount')->assertSee('Não foi possível concluir esta operação.');

        $this->assertHasNoRule($screen);
    }

    public function test_the_account_shows_what_is_in_review_until_when_and_the_parts_of_the_held_balance(): void
    {
        $this->heldTransfer();

        $screen = Livewire::actingAs($this->marina)->test(Account\Index::class)
            ->assertSee('Transferência de')->assertSee('em conferência')->assertSee('24/12/2026')
            ->assertViewHas('heldParts', fn (array $parts): bool => array_keys($parts) === ['em conferência']);

        $this->assertHasNoRule($screen);
        Livewire::actingAs($this->bruno)->test(Account\Index::class)->assertViewHas('reviews', []);
    }

    public function test_the_operator_reads_what_was_measured_and_approves(): void
    {
        $review = $this->heldTransfer();
        $screen = $this->queueOf($this->operator())
            ->assertSee('Marina Costa')->assertSee('Bruno Dias')->assertSee('60 pontos')->assertSee('24/12/2026')
            ->call('open', $review->id)->assertSee('primeiro envio para este destino')->assertSee('sem envios nos últimos 30 dias para comparar')
            ->call('approve')->assertHasErrors('note');

        $screen->set('note', self::NOTE)->call('approve')->assertHasNoErrors()->assertSee('Operação aprovada')->assertSee('Nenhuma operação em conferência');

        $this->assertSame([ReviewStatus::Approved, 260000], [$review->refresh()->status, $this->cents($this->bruno)]);
    }

    public function test_the_operator_rejects(): void
    {
        $review = $this->heldTransfer();
        $this->queueOf($this->operator())->call('open', $review->id)->set('note', self::NOTE)->call('reject')->assertHasNoErrors()->assertSee('Operação rejeitada');

        $this->assertSame([500000, 0, 500000], $this->balances($this->marina));
    }

    public function test_the_second_operator_reads_that_the_case_was_already_decided(): void
    {
        $review = $this->heldTransfer();
        $screen = $this->queueOf($this->operator('Otto Operador'))->call('open', $review->id)->set('note', self::NOTE);
        $this->reject($review);
        $everything = $this->snapshot();

        $screen->call('approve')->assertHasErrors('note')->assertSee('já foi decidido');

        $this->assertSame($everything, $this->snapshot());
    }

    public function test_a_blocked_account_can_only_be_rejected(): void
    {
        $review = $this->heldTransfer();
        $this->block($this->marina, BlockType::Total);

        $this->queueOf($this->operator('Otto Operador'))->call('open', $review->id)->set('note', self::NOTE)
            ->call('approve')->assertHasErrors('note')->assertSee('só pode ser rejeitada')
            ->call('reject')->assertHasNoErrors();
    }

    public function test_who_is_in_the_case_does_not_get_the_buttons(): void
    {
        $review = $this->heldTransfer();

        foreach ([$this->marina, $this->bruno] as $party) {
            $party->forceFill(['role' => 'operator'])->save();
            $this->queueOf($party)->call('open', $review->id)->assertSee('Você faz parte deste caso')->assertDontSee('Aprovar e enviar')
                ->set('note', self::NOTE)->call('approve')->assertHasErrors('note');
        }

        $this->assertSame(0, LedgerTransaction::query()->where('kind', 'transfer')->count());
    }

    public function test_the_panel_counts_the_queues_and_what_the_bank_did_not_answer(): void
    {
        $queues = fn (): array => array_map(fn (array $queue): array => [$queue['value'], $queue['detail']], Livewire::actingAs($this->operator())->test(Operator\Dashboard::class)->viewData('queues'));
        $review = $this->heldTransfer();
        $this->assertSame([['1', 'A mais antiga, até 24/12/2026'], ['0', 'Nada esperando'], ['0', 'Nada esperando'], ['0', 'Operações e contestações, desde o começo']], $queues());

        app(FraudReviewService::class)->expire($review);
        $this->assertSame([['0', 'Nada esperando'], ['0', 'Nada esperando'], ['0', 'Nada esperando'], ['1', 'Operações e contestações, desde o começo']], $queues());
    }

    public function test_the_trail_reads_in_plain_words(): void
    {
        $this->heldTransfer();
        $rows = app(AuditEventPresenter::class)->rows(AuditEvent::query()->where('event', AuditAction::FraudHeld)->get(), $this->operator());

        $this->assertSame(['Valor', 'Operação', 'Regras', 'Pontos'], array_keys($rows[0]['after']));
        $this->assertSame(['Transferência', 'Valor fora do hábito, Destino novo', '60'], [$rows[0]['after']['Operação'], $rows[0]['after']['Regras'], $rows[0]['after']['Pontos']]);
    }

    private function reviewedTransfer(string $amount): Testable
    {
        return Livewire::actingAs($this->marina)->test(Transfer\Index::class)->set('number', $this->walletOf($this->bruno)->number)->set('amount', $amount)->call('review')->assertSet('step', 'review');
    }

    private function queueOf(User $operator): Testable
    {
        return Livewire::actingAs($operator)->test(Operator\Reviews\Index::class);
    }

    private function assertHasNoRule(Testable $screen): void
    {
        foreach (self::INTERNAL as $text) {
            $screen->assertDontSee($text);
        }

        $this->assertStringNotContainsString((string) FraudReview::query()->sole()->score.' ', strip_tags($screen->html()));
    }
}

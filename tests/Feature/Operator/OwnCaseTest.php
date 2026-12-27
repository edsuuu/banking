<?php

declare(strict_types=1);

namespace Tests\Feature\Operator;

use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\BlockType;
use App\Domain\Money;
use App\Domain\Pix\MedSituation;
use App\Exceptions\Fraud\OperationHeldException;
use App\Livewire\Operator;
use App\Models\FraudReview;
use App\Models\PixMedCase;
use App\Models\User;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardService;
use App\Services\Fraud\FraudReviewService;
use App\Services\Pix\PixMedService;
use App\Services\Wallet\WalletService;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\WithOperators;
use Tests\Feature\Pix\PixTestCase;

/**
 * Bruno trabalha no banco e é cliente dele. Marina contestou um Pix que ele recebeu, Olga bloqueou a conta dele e a
 * triagem segurou um envio dele e outro para ele. Antes disso, ele cancelou uma compra no cartão.
 */
final class OwnCaseTest extends PixTestCase
{
    use WithOperators;

    private const string STORY = 'Um falso atendente me ligou e pediu o Pix';

    private const string RELEASE_NOTE = 'Cadastro conferido com o titular';

    private const string REVIEW_NOTE = 'Envio não reconhecido pelo titular';

    private const string CASE_NOTE = 'Quem pagou reconheceu a compra';

    private const int MISSING_CENTS = 7654321;

    private User $olga;

    private PixMedCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        session()->put('auth.password_confirmed_at', now()->getTimestamp());
        $this->olga = $this->operator('Olga Ferraz');

        $purchases = app(CardPurchaseService::class);
        $card = app(CardService::class)->order($this->walletOf($this->bruno), $this->bruno);
        $purchases->cancel($purchases->authorize($card, 'Mercado da Vila', 1000, 1, 'dele'), $this->bruno);

        config(['fraud.screening' => true, 'fraud.hold_at' => 20]);
        $sent = $this->heldTransfer($this->bruno, $this->marina, 'dele');
        $this->heldTransfer($this->marina, $this->bruno, 'para-ele');
        app(FraudReviewService::class)->reject($sent, self::REVIEW_NOTE, $this->olga, $this->justConfirmed());
        $this->heldTransfer($this->bruno, $this->marina, 'dele-de-novo');
        config(['fraud.screening' => false]);
        $payment = $this->send($this->keyOf($this->bruno), 5000);

        $this->releaseBlock($this->block($this->bruno, BlockType::Total, operator: $this->olga), $this->olga);
        $this->block($this->bruno, BlockType::Outbound, operator: $this->olga);
        $this->case = app(PixMedService::class)->open($this->walletOf($this->marina), $payment, MedSituation::Scam, self::STORY, $this->marina);
        $this->bruno->forceFill(['role' => 'operator'])->save();
    }

    public function test_the_operator_reads_nothing_of_the_investigation_about_their_own_account(): void
    {
        $secrets = [self::NOTE, self::RELEASE_NOTE, 'Olga', $this->case->protocol, 'Conta vista'];

        $this->accountOf($this->bruno, $this->bruno)->assertSee('Esta conta é sua')->assertSee('conferência de segurança')->assertDontSee($secrets);
        $this->accountOf($this->olga, $this->bruno)->assertSee($secrets);
    }

    public function test_the_operator_does_not_read_the_story_told_against_them(): void
    {
        $secrets = [self::STORY, $this->case->protocol, MedSituation::Scam->label(), 'Já separado'];

        $this->contestation($this->bruno)->assertSee('Você faz parte deste caso')->assertDontSee($secrets);
        $this->contestation($this->olga)->assertSee($secrets);
    }

    public function test_the_operator_in_the_case_is_not_told_about_the_operation_under_review(): void
    {
        $this->leaveTheCaseIncomplete();

        $this->contestation($this->bruno)->assertSee('Você faz parte deste caso')->assertDontSee('operação em conferência');
        $this->contestation($this->olga)->assertSee('operação em conferência');
    }

    public function test_the_operator_who_paid_reads_nothing_of_the_case_in_the_account_of_who_received(): void
    {
        $this->leaveTheCaseIncomplete();
        $this->marina->forceFill(['role' => 'operator'])->save();
        $secrets = [$this->case->protocol, 'Falta separar', Money::label(self::MISSING_CENTS)];

        // As notas dos outros bloqueios da conta continuam à vista: neles ela não é parte.
        $this->accountOf($this->marina, $this->bruno)->assertDontSee($secrets)->assertSee([self::NOTE, 'em que a sua conta é parte']);
        $this->accountOf($this->olga, $this->bruno)->assertSee($secrets)->assertDontSee('em que a sua conta é parte');

        app(PixMedService::class)->reject($this->case, self::CASE_NOTE, $this->olga, $this->justConfirmed());
        $this->accountOf($this->marina, $this->bruno)->assertDontSee([self::CASE_NOTE, ...$secrets]);
        $this->accountOf($this->olga, $this->bruno)->assertSee(self::CASE_NOTE);
    }

    public function test_the_operator_does_not_read_the_rules_that_held_an_operation_of_theirs(): void
    {
        $this->assertSame(2, FraudReview::query()->where('status', 'pending')->count());

        foreach (FraudReview::query()->where('status', 'pending')->pluck('id') as $id) {
            $this->review($this->bruno, $id)->assertSee('Você faz parte deste caso')->assertDontSee(['Destino novo', 'primeiro envio', 'pontos']);
            $this->review($this->olga, $id)->assertSee(['Destino novo', 'primeiro envio', '20 pontos']);
        }
    }

    public function test_the_trail_hides_who_decided_and_why_when_the_operator_is_in_the_case(): void
    {
        app(PixMedService::class)->accept($this->case, 'Golpe confirmado por telefone', $this->olga, $this->justConfirmed());
        $secrets = [self::NOTE, self::RELEASE_NOTE, self::REVIEW_NOTE, 'Golpe confirmado por telefone', 'Destino novo', '127.0.0.1'];

        Livewire::actingAs($this->bruno)->test(Operator\Audit\Index::class)
            ->assertSee(AuditAction::BlockCreated->label())->assertSee(AuditAction::MedDecided->label())->assertSee('a sua conta é parte')
            ->assertDontSee([...$secrets, 'Olga', 'Marina Costa']);
        Livewire::actingAs($this->olga)->test(Operator\Audit\Index::class)->assertSee(['Olga Ferraz', ...array_slice($secrets, 0, 5)])->assertDontSee('a sua conta é parte');

        // A contestação é gravada na conta de quem pagou, e por ali quem recebeu também não lê.
        $this->accountOf($this->bruno, $this->marina)->assertSee(AuditAction::MedDecided->label())->assertDontSee('Golpe confirmado por telefone');
    }

    public function test_the_trail_hides_who_cancelled_a_purchase_of_the_operator(): void
    {
        $trail = fn (User $operator): Testable => Livewire::actingAs($operator)->test(Operator\Audit\Index::class)->set('event', AuditAction::PurchaseCancelled->value);

        $trail($this->bruno)->assertSee('a sua conta é parte')->assertDontSee('Quem cancelou');
        $trail($this->olga)->assertSee('Quem cancelou')->assertSee('Cliente');
    }

    public function test_the_case_appears_among_the_events_of_the_account_it_blocks(): void
    {
        $this->accountOf($this->olga, $this->bruno)->assertSee(AuditAction::MedOpened->label());

        $rows = Livewire::actingAs($this->olga)->test(Operator\Audit\Index::class)
            ->set('event', AuditAction::MedOpened->value)->set('account', (string) $this->walletOf($this->bruno)->number)->viewData('rows');
        $this->assertCount(1, $rows);
    }

    public function test_the_panel_says_why_the_account_is_blocked_to_who_works_in_the_bank(): void
    {
        Livewire::actingAs($this->olga)->test(Operator\Dashboard::class)->assertSee('Pix recebido e contestado')->assertDontSee('que você recebeu');
    }

    private function heldTransfer(User $from, User $to, string $key): FraudReview
    {
        $this->assertThrows(
            fn () => app(WalletService::class)->transfer($this->walletOf($from), $this->walletOf($to), 100, $key, $this->justConfirmed()),
            OperationHeldException::class,
        );

        return FraudReview::query()->latest('id')->firstOrFail();
    }

    /**
     * Bruno já gastou parte do que o caso pede, e tem um envio em conferência que pode voltar para completar.
     */
    private function leaveTheCaseIncomplete(): void
    {
        $this->case->block?->update(['amount_cents' => self::MISSING_CENTS, 'pending_cents' => self::MISSING_CENTS]);
    }

    private function accountOf(User $operator, User $holder): Testable
    {
        return Livewire::actingAs($operator)->test(Operator\Accounts\Show::class, ['wallet' => $this->walletOf($holder)->id]);
    }

    private function contestation(User $operator): Testable
    {
        return Livewire::actingAs($operator)->test(Operator\Contestations\Index::class)->call('open', $this->case->id);
    }

    private function review(User $operator, int $id): Testable
    {
        return Livewire::actingAs($operator)->test(Operator\Reviews\Index::class)->call('open', $id);
    }
}

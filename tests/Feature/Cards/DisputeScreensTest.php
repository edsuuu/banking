<?php

declare(strict_types=1);

namespace Tests\Feature\Cards;

use App\Domain\Cards\DisputeReason;
use App\Domain\Cards\DisputeStatus;
use App\Livewire\Cards;
use App\Livewire\Operator;
use App\Models\Card;
use App\Models\CardDispute;
use App\Models\CardPurchase;
use App\Models\User;
use App\Services\Cards\CardDisputeService;
use App\Services\Cards\CardInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

final class DisputeScreensTest extends TestCase
{
    use RefreshDatabase;
    use WithBankInvariants;
    use WithCards;
    use WithOperators;

    private const string STORY = 'A cadeira nunca chegou';

    private User $marina;

    private Card $card;

    private CardPurchase $purchase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount('Marina Costa', 500000);
        $this->card = $this->cardOf($this->marina);
        $this->purchase = $this->buy($this->card, 25000);
        $this->actingAs($this->marina);
        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    protected function assertPostConditions(): void
    {
        $this->assertBankInvariants();
    }

    public function test_the_client_contests_from_the_card_in_four_steps(): void
    {
        $this->get(route('cards.index'))->assertSee('Contestar')->assertSee(route('cards.dispute', $this->purchase->id));

        $this->screen()->assertSet('amount', '250,00')
            ->call('choose')->assertHasErrors('reason')->assertSee('Escolha o motivo.')
            ->set('reason', 'inventado')->call('choose')->assertHasErrors('reason')
            ->set('reason', DisputeReason::NotReceived->value)->call('choose')->assertHasNoErrors()->assertSee('Quanto, e o que houve')
            ->set('amount', '250,01')->call('review')->assertHasErrors('amount')->assertSee('O valor passa do que resta desta compra, R$ 250,00.')
            ->set('amount', '0,00')->call('review')->assertHasErrors('amount')
            ->set('amount', '200,00')->set('description', self::STORY)->call('review')->assertHasNoErrors()->assertSee('Confira antes de contestar')->assertSee('03/02/2027')->assertSee('Ele só libera limite, e só vai para a conta, se a decisão for a seu favor')
            ->call('open')->assertHasNoErrors()->assertSee('Em análise')->assertSee(CardDispute::query()->sole()->protocol)->assertSee('Resposta do banco até')->assertSee('Ele só libera limite, e só vai para a conta, se a decisão for a seu favor')->assertDontSee('Já voltou');

        $this->get(route('cards.index'))->assertSee('Em contestação')->assertSee('R$ 200,00')->assertSee('Ver a contestação')
            ->assertSeeHtml('data-testid="card-used">R$ 250,00<')->assertSeeText('R$ 200,00 em contestação. O limite só volta se você ganhar.');
        $this->get(route('cards.invoice', $this->card->openInvoice()->id))->assertSee('Crédito provisório de Mercado da Vila, em contestação');
    }

    public function test_the_steps_cannot_be_skipped_and_a_long_story_is_refused(): void
    {
        $this->screen()->call('review')->call('open')->assertSet('step', 'reason');
        $this->screen()->set('reason', DisputeReason::NotReceived->value)->call('choose')
            ->set('description', str_repeat('a', 501))->call('review')->assertHasErrors('description')->assertSee('até 500 caracteres');

        $this->assertSame(0, CardDispute::query()->count());
    }

    public function test_a_purchase_that_cannot_be_contested_says_why(): void
    {
        $this->refundPurchase($this->purchase, 25000);

        $this->screen()->assertSee('Esta compra já foi estornada inteira')->assertDontSee('Por que você contesta?');
        $this->get(route('cards.index'))->assertSee('Estornada')->assertDontSee('>Contestar<', false);
    }

    public function test_the_operator_decides_and_the_client_reads_the_outcome_but_not_the_note(): void
    {
        $dispute = $this->dispute();
        $this->screenOfOperator()->assertSee('Marina Costa')->assertSee('Mercado da Vila')->assertSee('03/02/2027')->assertDontSee(self::STORY)
            ->call('open', $dispute->id)->assertSee(self::STORY)->assertSee($dispute->protocol)
            ->call('reject')->assertHasErrors('note')
            ->set('note', self::NOTE)->call('reject')->assertHasNoErrors()->assertSee('Decidida contra o cliente')->assertSee('Nenhuma compra contestada');

        $this->assertSame(DisputeStatus::Lost, $dispute->refresh()->status);
        $this->screen()->assertSee('Não aceita, crédito desfeito')->assertSee('O banco decidiu contra você')->assertDontSee(self::NOTE);
        $this->actingAs($this->marina)->get(route('cards.invoice', $this->card->openInvoice()->id))->assertSee('Crédito provisório desfeito');
    }

    public function test_in_favour_of_the_client_the_credit_stays(): void
    {
        $dispute = $this->dispute();
        $this->screenOfOperator()->call('open', $dispute->id)->set('note', self::NOTE)->call('accept')->assertHasNoErrors()->assertSee('Decidida a favor do cliente');

        $this->screen()->assertSee('Aceita, crédito definitivo')->assertSee('Já voltou');
        $this->get(route('cards.index'))->assertSee('Contestação aceita');
    }

    public function test_the_provisional_credit_is_shown_apart_and_cannot_be_received(): void
    {
        $refunded = $this->buy($this->card, 10000);
        $this->advance(6);
        app(CardInvoiceService::class)->pay($this->invoice($this->card, 1), $this->confirmation());
        $dispute = $this->dispute();
        $card = fn (): Testable => Livewire::actingAs($this->marina)->test(Cards\Index::class);

        $card()->assertSeeText('R$ 250,00 de crédito provisório')->assertDontSee('Receber crédito na conta')
            ->call('receiveCredit')->assertHasErrors('credit');

        $this->refundPurchase($refunded, 10000);
        $card()->assertSeeText('Você tem R$ 100,00 de crédito no cartão')->assertSeeText('R$ 250,00 de crédito provisório')
            ->call('receiveCredit')->assertHasNoErrors()->assertSee('R$ 100,00 na sua conta')->assertDontSee('Receber crédito na conta');

        app(CardDisputeService::class)->expire($dispute);
        $card()->assertSeeText('Você tem R$ 250,00 de crédito no cartão')->assertDontSeeText('provisório');
    }

    public function test_who_is_in_the_case_does_not_decide_it(): void
    {
        $dispute = $this->dispute();
        $this->marina->forceFill(['role' => 'operator'])->save();

        Livewire::actingAs($this->marina)->test(Operator\Contestations\Cards::class)->call('open', $dispute->id)->assertSee('Você faz parte deste caso')
            ->set('note', self::NOTE)->call('accept')->assertHasErrors('note');

        $this->assertSame(DisputeStatus::Open, $dispute->refresh()->status);
    }

    private function screen(): Testable
    {
        return Livewire::actingAs($this->marina)->test(Cards\Dispute::class, ['purchase' => $this->purchase->id]);
    }

    private function screenOfOperator(): Testable
    {
        return Livewire::actingAs($this->operator())->test(Operator\Contestations\Cards::class);
    }

    private function dispute(): CardDispute
    {
        return app(CardDisputeService::class)->open($this->purchase, DisputeReason::NotReceived, 25000, self::STORY, $this->marina);
    }
}

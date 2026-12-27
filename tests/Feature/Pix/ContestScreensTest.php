<?php

declare(strict_types=1);

namespace Tests\Feature\Pix;

use App\Domain\Pix\MedSituation;
use App\Domain\Pix\MedStatus;
use App\Domain\Pix\PixKey;
use App\Exceptions\Fraud\OperationHeldException;
use App\Livewire\Account;
use App\Livewire\Operator;
use App\Livewire\Pix;
use App\Models\FraudReview;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Services\Pix\PixMedService;
use App\Services\Wallet\WalletService;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\WithOperators;

final class ContestScreensTest extends PixTestCase
{
    use WithOperators;

    private const string STORY = 'Um falso atendente me ligou e pediu o Pix';

    private PixPayment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->payment = $this->send($this->keyOf($this->bruno), 50000);
        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_who_paid_contests_from_the_receipt_in_four_steps(): void
    {
        $this->actingAs($this->marina)->get(route('receipt.show', $this->payment->ledger_transaction_id))->assertSee('Contestar por golpe')->assertSee(route('pix.contest', $this->payment->id));

        $this->screen()->assertSee('Valor digitado errado e desacordo com a loja não entram aqui')
            ->call('choose')->assertHasErrors('situation')->assertSee('Escolha o que aconteceu.')
            ->set('situation', 'inventada')->call('choose')->assertHasErrors('situation')
            ->set('situation', MedSituation::Scam->value)->call('choose')->assertHasNoErrors()->assertSee('Conte como foi')
            ->set('description', self::STORY)->call('review')->assertSee('Confira antes de contestar')->assertSee('pode voltar tudo, uma parte ou nada')
            ->call('open')->assertHasNoErrors()->assertSee('Em análise')->assertSee(PixMedCase::query()->sole()->protocol)->assertSee('30/12/2026');

        $this->actingAs($this->marina)->get(route('receipt.show', $this->payment->ledger_transaction_id))->assertSee('Ver a contestação')->assertDontSee('Contestar por golpe');
    }

    public function test_another_situation_asks_for_the_story(): void
    {
        $this->screen()->set('situation', MedSituation::Other->value)->call('choose')
            ->call('review')->assertHasErrors('description')->assertSee('Conte o que aconteceu.')
            ->set('description', str_repeat('a', 2001))->call('review')->assertHasErrors('description')->assertSee('até 2000 caracteres');
    }

    public function test_the_steps_cannot_be_skipped(): void
    {
        $this->screen()->call('review')->call('open')->assertSet('step', 'situation');

        $this->assertSame(0, PixMedCase::query()->count());
    }

    public function test_a_pix_that_cannot_be_contested_says_why(): void
    {
        $outside = $this->send(PixKey::fromStored(self::EXTERNAL_KEY), 100, 'fora');

        Livewire::actingAs($this->marina)->test(Pix\Contest::class, ['payment' => $outside->id])->assertSee('O dinheiro foi para outro banco')->assertDontSee('O que aconteceu?');
        $this->actingAs($this->marina)->get(route('receipt.show', $outside->ledger_transaction_id))->assertDontSee('Contestar por golpe');
        $this->actingAs($this->bruno)->get(route('receipt.show', $this->payment->ledger_transaction_id))->assertDontSee('Contestar por golpe');
    }

    public function test_who_received_sees_the_block_and_the_deadline_and_nothing_of_the_case(): void
    {
        $case = $this->contest();

        $screen = Livewire::actingAs($this->bruno)->test(Account\Index::class)
            ->assertSee('contestação de um Pix que você recebeu')->assertSee('Marina Costa')->assertSee('23/12/2026')->assertSee('30/12/2026')
            ->assertSee(route('receipt.show', $this->payment->ledger_transaction_id));

        foreach ([self::STORY, $case->protocol, 'Golpe', 'Olga'] as $secret) {
            $screen->assertDontSee($secret);
        }

        $this->actingAs($this->bruno)->get(route('pix.refund', $this->payment->id))->assertOk()->assertSee('em análise por contestação')->assertDontSee('Valor a devolver');
        $this->actingAs($this->bruno)->get(route('receipt.show', $this->payment->ledger_transaction_id))->assertOk()->assertDontSee('Devolver este Pix')->assertDontSee($case->protocol);
    }

    public function test_who_paid_gives_up(): void
    {
        $this->contest();
        $this->screen()->call('giveUp')->assertHasNoErrors()->assertSee('Cancelada por quem pagou')->assertDontSee('Desistir da contestação');

        $this->assertSame(60000, $this->cents($this->bruno));
    }

    public function test_the_operator_opens_the_case_captures_what_came_in_and_accepts(): void
    {
        app(WalletService::class)->transfer($this->walletOf($this->bruno), $this->walletOf($this->holderWithAccount('Loja da Esquina')), 40000, 'gasto', $this->confirmation());
        $case = $this->contest();
        app(WalletService::class)->deposit($this->walletOf($this->bruno), 15000, 'entrou');

        $screen = Livewire::actingAs($this->operator())->test(Operator\Contestations\Index::class)
            ->assertSee('Marina Costa')->assertSee('Bruno Dias')->assertSee('30/12/2026')->assertSee('200,00')
            ->call('open', $case->id)->assertSee(self::STORY)->assertSee($case->protocol)->assertSee('Aceitar e devolver')->assertSee('350,00');

        $screen->call('accept')->assertHasErrors('note');
        $screen->set('note', self::NOTE)->call('accept')->assertHasNoErrors()->assertSee('Contestação aceita')->assertSee('Nenhum Pix contestado');

        $this->assertSame([MedStatus::PartiallyRefunded, 35000], [$case->refresh()->status, $case->refunded_cents]);
        $this->screen()->assertSee('Aceita, devolvida em parte')->assertSee('Voltou para você')->assertDontSee(self::NOTE);
    }

    /**
     * Bruno tentou mandar tudo para Carla antes da contestação, e a triagem segurou.
     */
    public function test_the_operator_reads_that_the_money_is_in_another_operation_and_decides_it_first(): void
    {
        config(['fraud.screening' => true, 'fraud.hold_at' => 0]);
        $this->assertThrows(
            fn () => app(WalletService::class)->transfer($this->walletOf($this->bruno), $this->walletOf($this->holderWithAccount('Carla Nunes')), 60000, 'segurada', $this->confirmation()),
            OperationHeldException::class,
        );
        $case = $this->contest();
        $operator = $this->operator();

        $screen = Livewire::actingAs($operator)->test(Operator\Contestations\Index::class)->assertDontSee('Retido fora deste caso')
            ->call('open', $case->id)->assertSee('operação em conferência')->assertSee('Retido fora deste caso')->assertSee('600,00')
            ->set('note', self::NOTE)->call('accept')->assertHasErrors('note')->assertSee('antes de aceitar.');
        $this->assertSame(MedStatus::Analysing, $case->refresh()->status);

        Livewire::actingAs($operator)->test(Operator\Reviews\Index::class)->call('open', FraudReview::query()->sole()->id)
            ->set('note', self::NOTE)->call('reject')->assertHasNoErrors();
        $screen->call('$refresh')->assertDontSee('Se ela for rejeitada')->assertDontSee('Retido fora deste caso')
            ->call('accept')->assertHasNoErrors()->assertSee('Contestação aceita');

        $this->assertSame([MedStatus::Refunded, 50000, 10000], [$case->refresh()->status, $case->refunded_cents, $this->cents($this->bruno)]);
    }

    public function test_who_is_in_the_case_does_not_decide_it(): void
    {
        $case = $this->contest();

        foreach ([$this->marina, $this->bruno] as $party) {
            $party->forceFill(['role' => 'operator'])->save();
            Livewire::actingAs($party)->test(Operator\Contestations\Index::class)->call('open', $case->id)->assertSee('Você faz parte deste caso')
                ->set('note', self::NOTE)->call('reject')->assertHasErrors('note');
        }

        $this->assertSame(MedStatus::Analysing, $case->refresh()->status);
    }

    private function screen(): Testable
    {
        return Livewire::actingAs($this->marina)->test(Pix\Contest::class, ['payment' => $this->payment->id]);
    }

    private function contest(): PixMedCase
    {
        return app(PixMedService::class)->open($this->walletOf($this->marina), $this->payment, MedSituation::Scam, self::STORY, $this->marina);
    }
}

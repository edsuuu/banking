<?php

declare(strict_types=1);

namespace Tests\Feature\Pix;

use App\Domain\Pix\BrCode;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixLimitPeriod;
use App\Livewire\Pix\Keys;
use App\Livewire\Pix\Limits;
use App\Livewire\Pix\Receive;
use App\Livewire\Pix\ReceiveFromOutside;
use App\Livewire\Pix\Refund;
use App\Models\PixKeyRegistration;
use App\Models\PixPayment;
use App\Models\PixRefund;
use App\Services\Pix\PixLimitService;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

final class PixScreensTest extends PixTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_a_code_is_generated_with_and_without_amount_and_reads_back(): void
    {
        $key = $this->keyOf($this->marina);
        $screen = Livewire::actingAs($this->marina)->test(Receive::class)->call('generate')->assertHasNoErrors()->assertSeeHtml('<svg');
        $open = BrCode::read($screen->get('payload'));
        $this->assertSame([$key->value, null, null], [$open->key->value, $open->cents, $open->txid]);
        $this->assertSame(['Marina Costa', 'Sao Paulo'], [$open->name, $open->city]);

        $screen->set('amount', '1.234,56')->set('txid', 'PEDIDO42')->set('description', 'Aula de violão')->call('generate')->assertHasNoErrors()->assertSee('R$ 1.234,56');
        $fixed = BrCode::read($screen->get('payload'));
        $this->assertSame([123456, 'PEDIDO42', 'Aula de violao'], [$fixed->cents, $fixed->txid, $fixed->description]);
    }

    public function test_the_code_form_explains_what_is_wrong_and_uses_only_own_keys(): void
    {
        $other = PixKeyRegistration::query()->where('key', $this->keyOf($this->bruno)->value)->sole();
        $screen = Livewire::actingAs($this->marina)->test(Receive::class)->assertSee('Cadastre uma chave');
        $this->keyOf($this->marina, PixKeyType::Random);

        $screen->set('keyId', (string) $other->id)->call('generate')->assertHasErrors('keyId');
        $own = PixKeyRegistration::query()->where('wallet_id', $this->walletOf($this->marina)->id)->sole();
        $screen->set('keyId', (string) $own->id)->set('txid', 'pedido 42')->call('generate')->assertHasErrors('txid');
        $screen->set('txid', '')->set('amount', '0,00')->call('generate')->assertHasErrors('amount');
        $screen->set('amount', '')->set('description', str_repeat('a', 60))->call('generate')->assertHasErrors('description');
    }

    public function test_a_pix_from_outside_credits_only_with_the_simulator_on(): void
    {
        $receive = fn (): Testable => Livewire::actingAs($this->marina)->test(ReceiveFromOutside::class)->set('payer', self::EXTERNAL_KEY)->set('amount', '80,00')->call('receive');

        $receive()->assertHasNoErrors()->assertSee('R$ 80,00');
        $this->assertSame(508000, $this->cents($this->marina));
        $this->actingAs($this->marina)->get('/pix/receber')->assertSee('Simulador');

        config(['banking.simulator' => false]);
        $receive()->assertNotFound();
        $this->assertSame(508000, $this->cents($this->marina));
        $this->actingAs($this->marina)->get('/pix/receber')->assertOk()->assertDontSee('Simulador');
    }

    public function test_keys_are_registered_by_type_and_removed_only_by_the_owner(): void
    {
        $screen = Livewire::actingAs($this->marina)->test(Keys::class)->assertSee('confirmaria a posse')
            ->set('type', 'email')->call('register')->assertHasNoErrors()->assertSee($this->marina->email);
        $screen->set('type', 'cnpj')->call('register')->assertHasErrors('type');
        $screen->set('type', 'passaporte')->call('register')->assertHasErrors('type');
        $id = PixKeyRegistration::query()->sole()->id;

        Livewire::actingAs($this->bruno)->test(Keys::class)->call('remove', $id)->assertNotFound();
        $this->assertSame(1, PixKeyRegistration::query()->count());
        Livewire::actingAs($this->marina)->test(Keys::class)->call('remove', $id)->assertSee('Nenhuma chave ainda');
        $this->assertSame(0, PixKeyRegistration::query()->count());
    }

    public function test_limits_fall_now_and_rise_tomorrow(): void
    {
        $screen = Livewire::actingAs($this->marina)->test(Limits::class)->assertSee(['Pix para pessoas', 'Pix para empresas']);
        $screen->set('night', '0,00')->call('save', 'night')->assertHasNoErrors()->assertSee('já está valendo');
        $this->assertSame(0, app(PixLimitService::class)->limit($this->walletOf($this->marina), PixLimitPeriod::Night));

        $screen->set('day', '9.000,00')->call('save', 'day')->assertSee(['vale a partir de 24/12/2026 às 14:00', 'sempre aceito']);
        $this->assertSame(500000, app(PixLimitService::class)->limit($this->walletOf($this->marina), PixLimitPeriod::Day));
        $screen->call('save', 'transfer_night')->assertNotFound();
    }

    public function test_a_limit_does_not_change_with_the_confirmation_expired(): void
    {
        $screen = Livewire::actingAs($this->marina)->test(Limits::class)->set('day', '9.000,00');
        $this->travel(16)->minutes();

        $screen->call('save', 'day')->assertRedirect(route('password.confirm'));
        $this->assertDatabaseCount('pix_limits', 0);
    }

    public function test_the_receiver_gives_back_part_and_sees_the_rest(): void
    {
        $payment = $this->received();
        $screen = $this->refundScreen($payment)->assertSet('amount', '200,00')->assertSee(['Marina Costa', '23/12/2026', 'MED']);

        $screen->set('amount', '50,00')->set('description', 'Troco')->call('refund')->call('refund')->assertHasNoErrors()->assertSee('Devolução feita');
        $this->assertSame([5000, 1], [$payment->refresh()->refunded_cents, PixRefund::query()->count()]);
        $this->refundScreen($payment)->assertSet('amount', '150,00')->set('amount', '150,01')->call('refund')->assertHasErrors('amount')->assertSee('R$ 150,00');
    }

    public function test_a_refund_with_the_confirmation_expired_moves_nothing(): void
    {
        $payment = $this->received();
        $screen = $this->refundScreen($payment);
        $this->travel(16)->minutes();

        $screen->call('refund')->assertRedirect(route('password.confirm'));
        $this->assertSame(0, $payment->refresh()->refunded_cents);
    }

    public function test_a_pix_of_someone_else_cannot_be_given_back(): void
    {
        $payment = $this->received();

        foreach ([$this->marina, $this->holderWithAccount('Caio Ramos')] as $stranger) {
            $this->actingAs($stranger)->get("/pix/devolver/{$payment->id}")->assertNotFound();
            Livewire::actingAs($stranger)->test(Refund::class, ['payment' => $payment->id])->assertNotFound();
        }

        $this->actingAs($this->bruno)->get('/pix/devolver/999999')->assertNotFound();
        $this->actingAs($this->bruno)->get("/pix/devolver/{$payment->id}")->assertOk();
    }

    public function test_the_receipts_show_both_identifiers_and_neither_agency_nor_account(): void
    {
        $payment = $this->received();
        $this->refundScreen($payment)->set('amount', '50,00')->call('refund');
        $refund = PixRefund::query()->sole();

        foreach ([$this->marina, $this->bruno] as $side) {
            $this->actingAs($side)->get("/comprovante/{$payment->ledger_transaction_id}")->assertOk()
                ->assertSee([$payment->end_to_end_id, $refund->return_id, 'Marina Costa', 'Bruno Dias', config('pix.institution.name'), $payment->payer_document])
                ->assertDontSee('Agência');
            $this->actingAs($side)->get("/comprovante/{$refund->ledger_transaction_id}")->assertOk()
                ->assertSee([$payment->end_to_end_id, $refund->return_id, 'R$ 50,00', 'R$ 200,00'])
                ->assertDontSee('Agência');
        }

        $this->actingAs($this->holderWithAccount('Caio Ramos'))->get("/comprovante/{$payment->ledger_transaction_id}")->assertNotFound();
    }

    private function received(): PixPayment
    {
        return $this->send($this->keyOf($this->bruno), 20000);
    }

    private function refundScreen(PixPayment $payment): Testable
    {
        return Livewire::actingAs($this->bruno)->test(Refund::class, ['payment' => $payment->id]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Pix;

use App\Domain\Pix\BrCode;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixLimitPeriod;
use App\Livewire\Pix\Index;
use App\Models\PixPayment;
use App\Services\Pix\PixLimitService;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

final class SendScreenTest extends PixTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_the_name_and_the_masked_document_appear_before_the_money_moves(): void
    {
        $this->bruno->update(['document' => '333.444.555-08']);
        $this->keyOf($this->bruno, PixKeyType::Email);

        $screen = $this->find($this->bruno->email)->assertHasNoErrors()
            ->assertSee(['Bruno Dias', '***.444.555-**', config('pix.institution.name')])
            ->assertDontSee(['333.444.555-08', 'Agência', $this->walletOf($this->bruno)->number]);
        $screen->set('amount', '150,00')->set('description', 'Almoço')->call('review')->assertHasNoErrors()->assertSee(['R$ 150,00', 'Almoço', 'R$ 4.850,00', $this->bruno->email]);
        $this->assertSame(500000, $this->cents($this->marina));

        $screen->call('confirm')->call('confirm')->assertHasNoErrors()->assertSee('Pix enviado');

        $this->assertSame([485000, 25000], [$this->cents($this->marina), $this->cents($this->bruno)]);
        $this->assertSame('Almoço', PixPayment::query()->sole()->description);
    }

    public function test_a_code_with_amount_goes_straight_to_the_review_and_never_shows_the_key(): void
    {
        $code = new BrCode($this->keyOf($this->bruno, PixKeyType::Random), 'Nome Mentiroso', 'Sao Paulo', 12345, 'PEDIDO42', 'Caneca <b>azul</b>');

        $screen = $this->find($code->payload())->assertSet('step', 'review')
            ->assertSee(['Bruno Dias', 'R$ 123,45', 'Caneca <b>azul</b>', 'PEDIDO42'])
            ->assertDontSee('Nome Mentiroso')
            ->assertDontSeeHtml('<dd class="figure font-semibold [overflow-wrap:anywhere]">'.$code->key->value);
        $screen->set('amount', '1,00')->set('description', 'x')->call('confirm')->assertSee('Pix enviado');

        $payment = PixPayment::query()->sole();
        $this->assertSame([12345, 'PEDIDO42', null, null], [$payment->amount_cents, $payment->txid, $payment->description, $payment->visibleKey()]);
    }

    public function test_a_code_without_amount_asks_for_it(): void
    {
        $code = new BrCode($this->keyOf($this->bruno), 'Bruno', 'Rio');

        $this->find($code->payload())->assertSet('step', 'amount')->set('amount', '10,00')->call('review')->call('confirm')->assertSee('Pix enviado');

        $this->assertSame(20000 - 9000, $this->cents($this->bruno));
    }

    #[DataProvider('refusedDestinations')]
    public function test_a_wrong_destination_is_explained(string $typed, string $message): void
    {
        $this->find($typed)->assertHasErrors('code')->assertSee($message)->assertSet('step', 'form');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedDestinations(): array
    {
        $payload = (new BrCode(PixKey::fromStored(self::EXTERNAL_KEY), 'Rafael', 'Rio'))->payload();

        return [
            'vazio' => ['', 'Informe a chave'],
            'chave de ninguém' => ['ninguem@example.com', 'Não achamos essa chave'],
            'não é chave' => ['oi', 'não parece uma chave'],
            'código adulterado' => [str_replace('Rafael', 'Rafaal', $payload), 'não confere'],
            'código cortado' => [substr($payload, 0, -10), 'não confere'],
            'texto enorme' => [str_repeat('0', 5000), 'longo demais'],
        ];
    }

    public function test_ones_own_key_is_refused(): void
    {
        $this->keyOf($this->marina);

        $this->find($this->marina->email)->assertHasErrors('code')->assertSee('Essa chave é sua');
    }

    public function test_the_review_says_when_balance_or_limit_do_not_allow(): void
    {
        $this->keyOf($this->bruno);
        $this->find($this->bruno->email)->set('amount', '5.000,01')->call('review')->assertHasErrors('amount')->assertSee('Saldo insuficiente');

        app(PixLimitService::class)->change($this->walletOf($this->marina), PixLimitPeriod::Day, 5000, $this->confirmation());
        $this->find($this->bruno->email)->set('amount', '50,01')->call('review')->assertHasErrors('amount')->assertSee('Restam R$ 50,00 até as 20h');
    }

    public function test_an_expired_confirmation_moves_nothing_and_asks_again(): void
    {
        $this->keyOf($this->bruno);
        $screen = $this->find($this->bruno->email)->set('amount', '10,00')->call('review');
        $this->travel(16)->minutes();

        $screen->call('confirm')->assertRedirect(route('password.confirm'));

        $this->assertSame([500000, 0], [$this->cents($this->marina), PixPayment::query()->count()]);
    }

    public function test_key_lookups_are_limited_per_minute(): void
    {
        $this->keyOf($this->bruno);

        for ($attempt = 0; $attempt < config('banking.security.money_actions_per_minute'); $attempt++) {
            $this->find("ninguem{$attempt}@example.com");
        }

        $this->find($this->bruno->email)->assertHasErrors('code')->assertSee('Muitas tentativas')->assertDontSee('Bruno Dias');
    }

    #[DataProvider('lockedProperties')]
    public function test_what_was_reviewed_cannot_be_changed_by_the_browser(string $property, mixed $value): void
    {
        $this->keyOf($this->bruno);
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->find($this->bruno->email)->set($property, $value);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function lockedProperties(): array
    {
        return [
            'chave' => ['key', self::EXTERNAL_KEY],
            'cadastro' => ['registrationId', 999],
            'valor' => ['reviewedCents', 1],
            'valor do código' => ['codeCents', 1],
            'etapa' => ['step', 'review'],
            'operação' => ['operationKey', 'x'],
            'nome' => ['receiverName', 'Outro'],
        ];
    }

    public function test_confirming_without_review_does_nothing(): void
    {
        $this->keyOf($this->bruno);
        $this->find($this->bruno->email)->set('amount', '10,00')->call('confirm');

        $this->assertSame(0, PixPayment::query()->count());
    }

    public function test_the_page_asks_for_identity_and_shows_the_last_pix(): void
    {
        $this->send($this->keyOf($this->bruno), 1000);

        $this->actingAs($this->bruno)->get('/pix')->assertOk()->assertSee(['Pix recebido de', 'Marina Costa', 'Devolver']);
        $this->actingAs($this->marina)->get('/pix')->assertOk()->assertSee('Pix enviado para')->assertDontSee('Devolver');
        session()->forget('auth.password_confirmed_at');
        $this->actingAs($this->marina)->get('/pix')->assertRedirect(route('password.confirm'));
    }

    private function find(string $code): Testable
    {
        return Livewire::actingAs($this->marina)->test(Index::class)->set('code', $code)->call('find');
    }
}

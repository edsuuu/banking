<?php

declare(strict_types=1);

namespace Tests\Feature\Cards;

use App\Domain\Blocks\BlockType;
use App\Domain\Cards\CardStatus;
use App\Domain\Cards\PurchaseStatus;
use App\Livewire\Cards\Index;
use App\Livewire\Cards\Invoice;
use App\Models\AuditEvent;
use App\Models\Card;
use App\Models\CardPurchase;
use App\Models\User;
use App\Services\Audit\AuditEventPresenter;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

final class CardScreensTest extends TestCase
{
    use RefreshDatabase;
    use WithBankInvariants;
    use WithCards;
    use WithOperators;

    private User $marina;

    protected function setUp(): void
    {
        parent::setUp();

        config(['banking.simulator' => true]);
        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount('Marina Costa', 500000);
        $this->actingAs($this->marina);
        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_without_a_card_the_screen_offers_one_and_ordering_shows_it(): void
    {
        $this->get(route('cards.index'))->assertOk()->assertSee('Pedir cartão')->assertDontSee('Passar no cartão');

        $screen = $this->screen()->call('order')->assertHasNoErrors()->assertDontSee('Pedir cartão');

        $card = Card::query()->sole();
        $screen->assertSee($card->last4)->assertSee('R$ 5.000,00')->assertSee('Nenhuma compra ainda')->assertSee('Passar no cartão');
    }

    public function test_a_purchase_goes_from_the_store_to_the_invoice_and_back(): void
    {
        $card = $this->cardOf($this->marina);
        $screen = $this->purchase('300,00', '3')->assertHasNoErrors()->assertSee('Compra autorizada')->assertSee('R$ 4.700,00');
        $purchase = CardPurchase::query()->sole();
        $this->assertSame([], $this->invoiceLines($card)[1]);

        $screen->call('capture', $purchase->id)->assertHasNoErrors()->assertSee('Compra confirmada');
        $this->assertSame([1 => [10000], 2 => [10000], 3 => [10000]], $this->invoiceLines($card));

        $screen->set('refundPurchaseId', (string) $purchase->id)->set('refundAmount', '150,00')->call('refund')->assertHasNoErrors()->assertSee('Estorno de R$ 150,00');
        $screen->set('refundPurchaseId', (string) $purchase->id)->set('refundAmount', '200,00')->call('refund')->assertHasErrors('refundAmount')->assertSee('Resta R$ 150,00');
        $this->assertSame(15000, $this->used($card));
        $this->assertBankInvariants();
    }

    public function test_the_store_gives_up_and_the_limit_comes_back(): void
    {
        $card = $this->cardOf($this->marina);
        $screen = $this->purchase('300,00');

        $screen->call('cancel', CardPurchase::query()->sole()->id)->assertHasNoErrors()->assertSee('Compra cancelada');

        $this->assertSame([0, PurchaseStatus::Cancelled], [$this->used($card), CardPurchase::query()->sole()->status]);
        $this->assertSame(['Sistema', 'Loja'], $this->whoCancelled());
    }

    /**
     * Cancelar só devolve limite: nenhum bloqueio impede, e o simulador não faz parte.
     */
    #[DataProvider('blocks')]
    public function test_the_client_cancels_what_the_store_has_not_captured_and_twice_counts_once(string $block): void
    {
        config(['banking.simulator' => false]);
        $card = $this->cardOf($this->marina);
        $purchase = $this->authorizePurchase($card, 30000, 3);
        $this->authorizePurchase($card, 1000);

        match ($block) {
            'nenhum' => null,
            'cartão' => app(CardService::class)->block($card, $this->marina),
            default => $this->block($this->marina, BlockType::from($block)),
        };

        $this->screen()->assertSeeHtml("cancelPurchase({$purchase->id})")
            ->call('cancelPurchase', $purchase->id)->assertHasNoErrors()->assertSee('Compra em Mercado da Vila cancelada')->assertSee('R$ 300,00')
            ->assertDontSeeHtml("cancelPurchase({$purchase->id})")
            ->call('cancelPurchase', $purchase->id)->assertHasNoErrors();

        $this->assertSame([1000, PurchaseStatus::Cancelled], [$this->used($card), $purchase->refresh()->status]);
        $this->assertSame(['Marina Costa', 'Cliente'], $this->whoCancelled());
        $this->assertBankInvariants();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function blocks(): array
    {
        return ['sem bloqueio' => ['nenhum'], 'cartão bloqueado' => ['cartão'], 'conta sem saída' => [BlockType::Outbound->value], 'conta parada' => [BlockType::Total->value]];
    }

    public function test_the_client_who_arrives_after_the_store_reads_why_and_can_contest(): void
    {
        $card = $this->cardOf($this->marina);
        $purchase = $this->authorizePurchase($card, 30000);
        $screen = $this->screen();
        app(CardPurchaseService::class)->capture($purchase);

        $screen->call('cancelPurchase', $purchase->id)->assertHasErrors("cancellation.{$purchase->id}")
            ->assertSee('já foi confirmada pela loja')->assertDontSeeHtml("cancelPurchase({$purchase->id})")->assertSee(route('cards.dispute', $purchase->id));
        $this->assertSame([30000, 0], [$this->used($card), AuditEvent::query()->where('event', 'card.purchase_cancelled')->count()]);
    }

    public function test_the_store_that_arrives_after_the_client_reads_why(): void
    {
        $card = $this->cardOf($this->marina);
        $purchase = $this->authorizePurchase($card, 30000);
        $screen = $this->screen();
        app(CardPurchaseService::class)->cancel($purchase, $this->marina);

        $screen->call('capture', $purchase->id)->assertHasErrors('store')->assertSee('Esta compra já foi cancelada.');
        $this->assertSame(0, $this->used($card));
    }

    public function test_an_expired_purchase_is_not_cancelled(): void
    {
        $purchase = $this->authorizePurchase($this->cardOf($this->marina), 30000);
        $screen = $this->screen();
        $this->advance(8);

        $screen->call('cancelPurchase', $purchase->id)->assertSee('O prazo da loja para confirmar esta compra venceu.');
        $this->assertSame(PurchaseStatus::Expired, $purchase->refresh()->status);
    }

    public function test_the_purchase_of_someone_else_is_not_found(): void
    {
        $this->cardOf($this->marina);
        $bruno = $this->holderWithAccount('Bruno Dias', 0);
        $purchase = $this->authorizePurchase($this->cardOf($bruno), 30000);

        $this->screen()->call('cancelPurchase', $purchase->id)->assertNotFound();
        $this->assertSame(PurchaseStatus::Authorized, $purchase->refresh()->status);
    }

    public function test_invoices_come_in_the_order_people_expect_without_the_empty_future_ones(): void
    {
        $card = $this->cardOf($this->marina);
        $refunded = $this->buy($card, 50000, 5);
        $this->buy($card, 9000, 4);
        $this->refundPurchase($refunded, 50000);
        $this->buy($card, 5000);

        // 01 e 02 pagas, 03 fechada, 04 aberta. Mais uma futura com parcela, a 05, e outra que o estorno zerou, a 06.
        foreach ([6, 31] as $number => $days) {
            $this->advance($days);
            app(CardInvoiceService::class)->pay($this->invoice($card, $number + 1), $this->confirmation());
        }

        $this->advance(28);
        $this->buy($card, 4000, 2);
        $this->refundPurchase($this->buy($card, 9000, 3), 9000);

        $lists = $this->screen()->viewData('invoiceLists');
        $this->assertSame(['Faturas' => ['03/2027', '04/2027', '05/2027'], 'Faturas passadas' => ['02/2027', '01/2027']], array_map(fn (array $invoices): array => array_column($invoices, 'month'), $lists));
        $this->assertSame(['Fechada', 'Aberta', 'Futura'], array_column($lists['Faturas'], 'status'));
        $this->assertSame('scheduled', $this->invoice($card, 6)->status->value);
    }

    public function test_a_declined_purchase_says_why_and_stays_in_the_list(): void
    {
        $this->cardOf($this->marina);

        $this->purchase('5.000,01')->assertSee('Compra recusada. Limite insuficiente')->assertSee('Recusada: limite insuficiente');
        $this->assertSame(PurchaseStatus::Declined, CardPurchase::query()->sole()->status);
    }

    /**
     * @param  array<string, string>  $fields
     */
    #[DataProvider('badPurchases')]
    public function test_a_bad_purchase_is_refused_in_the_field(array $fields, string $field): void
    {
        $this->cardOf($this->marina);
        $screen = $this->screen()->set('merchant', 'Mercado')->set('amount', '10,00')->set('installments', '1');

        foreach ($fields as $name => $value) {
            $screen->set($name, $value);
        }

        $screen->call('authorizePurchase')->assertHasErrors($field);
        $this->assertSame(0, CardPurchase::query()->count());
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function badPurchases(): array
    {
        return [
            'sem loja' => [['merchant' => '  '], 'merchant'],
            'número de cartão no lugar da loja' => [['merchant' => 'Loja 4111 1111 1111 1111'], 'merchant'],
            'sem valor' => [['amount' => ''], 'amount'],
            'valor zero' => [['amount' => '0,00'], 'amount'],
            'treze parcelas' => [['installments' => '13'], 'installments'],
            'parcela que não é número' => [['installments' => 'x'], 'installments'],
            'parcela sem centavo' => [['amount' => '0,05', 'installments' => '12'], 'amount'],
        ];
    }

    public function test_the_holder_blocks_at_once_and_unblocks_with_a_recent_confirmation(): void
    {
        $card = $this->cardOf($this->marina);
        session()->forget('auth.password_confirmed_at');

        $screen = $this->screen()->call('block')->assertHasNoErrors()->assertNoRedirect()->assertSee('Desbloquear cartão');
        $this->assertSame(CardStatus::Blocked, $card->refresh()->status);

        $screen->call('unblock')->assertRedirect(route('password.confirm'));
        $this->assertSame(CardStatus::Blocked, $card->refresh()->status);

        session()->put('auth.password_confirmed_at', now()->getTimestamp());
        $this->screen()->call('unblock')->assertHasNoErrors()->assertSee('Bloquear cartão');
        $this->assertSame(CardStatus::Active, $card->refresh()->status);
    }

    public function test_the_invoice_is_paid_from_its_screen_with_a_receipt(): void
    {
        $card = $this->cardOf($this->marina);
        $this->buy($card, 30000, 3);
        $invoice = $this->invoice($card, 1);
        $this->get(route('cards.invoice', $invoice->id))->assertOk()->assertSee('Mercado da Vila, parcela 1 de 3')->assertDontSee('Pagar fatura');

        $this->advance(6);
        $screen = Livewire::test(Invoice::class, ['invoice' => $invoice->id])->assertSee('Pagar R$ 100,00')->call('pay')->assertHasNoErrors()->assertSee('Fatura paga')->assertDontSee('Pagar R$ 100,00');

        $screen->assertSee('Falta pagar');
        $this->screen()->assertSeeInOrder(['Faturas', '01/2027', 'R$ 100,00', 'Paga']);

        $transactionId = $this->invoice($card, 1)->paid_transaction_id;
        $screen->assertSee(route('receipt.show', $transactionId));
        $this->get(route('receipt.show', $transactionId))->assertOk()->assertSee('Pagamento da fatura de 01/2027');
        $this->get(route('statement.index'))->assertOk()->assertSee('Pagamento da fatura de 01/2027');
    }

    public function test_paying_without_balance_explains_and_an_overdue_invoice_warns_on_the_card(): void
    {
        $card = $this->cardOf($this->marina);
        $this->buy($card, 10000);
        $this->advance(14);
        $this->emptyAccount($this->marina);

        $this->screen()->assertSee('venceu em 17/01/2027');
        Livewire::test(Invoice::class, ['invoice' => $this->invoice($card, 1)->id])->assertSee('Vencida')->call('pay')->assertHasErrors('payment')->assertSee('Saldo insuficiente');
    }

    public function test_the_credit_appears_only_when_there_is_one_and_goes_to_the_account(): void
    {
        $card = $this->cardOf($this->marina);
        $purchase = $this->buy($card, 10000);
        $this->screen()->assertDontSee('Receber crédito na conta');
        $this->advance(6);
        app(CardInvoiceService::class)->pay($this->invoice($card, 1), $this->confirmation());
        $this->refundPurchase($purchase, 10000);

        $this->screen()->assertSeeHtml('data-testid="card-used">R$ 0,00<')->assertSee('Receber crédito na conta')->call('receiveCredit')->assertHasNoErrors()->assertSee('R$ 100,00 na sua conta')->assertDontSee('Receber crédito na conta');
        $this->assertSame([500000, 0], [$this->cents($this->marina), $this->receivable($card)]);
    }

    public function test_a_blocked_account_reads_why_it_cannot_ask_for_a_card(): void
    {
        $this->block($this->marina, BlockType::Total);

        $this->screen()->call('order')->assertHasErrors('card');
        $this->assertSame(0, Card::query()->count());
    }

    public function test_with_the_simulator_off_there_is_no_store(): void
    {
        $this->cardOf($this->marina);
        config(['banking.simulator' => false]);

        $this->screen()->assertDontSee('Passar no cartão')->assertDontSee('Simulador');
    }

    public function test_the_name_of_the_store_is_shown_as_text(): void
    {
        $this->cardOf($this->marina);

        $this->purchase('10,00', '1', '<script>alert(1)</script>')->assertDontSeeHtml('<script>alert(1)</script>')->assertSee('<script>alert(1)</script>');
    }

    /**
     * @return array{string, string} quem agiu e em nome de quem, como a tela Auditoria mostra
     */
    private function whoCancelled(): array
    {
        [$row] = app(AuditEventPresenter::class)->rows(AuditEvent::query()->where('event', 'card.purchase_cancelled')->get());
        $this->assertSame('R$ 300,00', str_replace("\u{a0}", ' ', $row['after']['Valor']));

        return [$row['who'], $row['after']['Quem cancelou']];
    }

    private function screen(): Testable
    {
        return Livewire::test(Index::class);
    }

    private function purchase(string $amount, string $installments = '1', string $merchant = 'Mercado da Vila'): Testable
    {
        return $this->screen()->set('merchant', $merchant)->set('amount', $amount)->set('installments', $installments)->call('authorizePurchase');
    }
}

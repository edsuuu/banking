<?php

declare(strict_types=1);

namespace Tests\Feature\Refunds;

use App\Domain\Cards\DisputeReason;
use App\Domain\Pix\MedSituation;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Livewire\Refunds\Index;
use App\Models\Card;
use App\Models\PixPayment;
use App\Models\User;
use App\Services\Cards\CardDisputeService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixMedService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\WithOperators;
use Tests\Feature\Cards\WithCards;
use Tests\TestCase;

final class RefundsScreenTest extends TestCase
{
    use RefreshDatabase;
    use WithCards;
    use WithOperators;

    private User $marina;

    private User $bruno;

    private PixKey $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount('Marina Costa', 500000);
        $this->bruno = $this->holderWithAccount('Bruno Dias', 500000);
        $this->key = PixKey::fromStored(app(PixKeyService::class)->register($this->walletOf($this->bruno), PixKeyType::Email)->key);
    }

    public function test_the_five_kinds_show_state_and_deadline(): void
    {
        $card = $this->cardOf($this->marina);
        $refunded = $this->send(10000, 'devolvido');
        app(PixRefundService::class)->refund($this->walletOf($this->bruno), $refunded, 4000, 'devolve', $this->confirmation());
        app(PixMedService::class)->open($this->walletOf($this->marina), $this->send(5000, 'golpe'), MedSituation::Scam, '', $this->marina);
        app(CardPurchaseService::class)->cancel($this->authorizePurchase($card, 1500));
        $this->refundPurchase($this->buy($card, 30000, 3), 15000);
        $this->contest($card, 25000);

        $this->assertSame([
            ['Compra cancelada', 'R$ 15,00', 'Limite devolvido', 'Não chegou à fatura'],
            ['Contestação de compra', 'R$ 250,00', 'Crédito provisório', 'Resposta até 03/02/2027'],
            ['Estorno de compra', 'R$ 150,00', 'Crédito na fatura', 'Nas faturas de 02/2027 a 03/2027'],
            ['Pix contestado por golpe', 'R$ 50,00', 'Em análise', 'Resposta até 11/01/2027'],
            ['Pix devolvido a você', 'R$ 40,00', 'Concluído', 'Já está na conta'],
        ], $this->rowsOf($this->marina));
        $this->actingAs($this->marina)->get(route('refunds.index'))->assertOk()->assertSee('Reembolsos')->assertSee('Bruno Dias')->assertSee('04/01/2027');
    }

    public function test_nothing_of_another_person_and_an_empty_screen_says_so(): void
    {
        $this->contest($this->cardOf($this->marina), 25000);
        app(PixRefundService::class)->refund($this->walletOf($this->bruno), $this->send(10000, 'devolvido'), 4000, 'devolve', $this->confirmation());

        $this->assertCount(2, $this->rowsOf($this->marina));
        // Bruno devolveu: para ele não é reembolso, é uma saída.
        $this->assertSame([], $this->rowsOf($this->bruno));
        $this->actingAs($this->bruno)->get(route('refunds.index'))->assertOk()->assertSee('Nenhum reembolso nos últimos 90 dias')->assertDontSee('Mercado da Vila');
    }

    public function test_a_decided_contest_is_one_line_with_what_came_back(): void
    {
        $contests = app(PixMedService::class);
        $contests->accept($contests->open($this->walletOf($this->marina), $this->send(5000, 'golpe'), MedSituation::Scam, '', $this->marina), self::NOTE, $this->operator(), $this->justConfirmed());

        $this->assertSame([['Pix contestado por golpe', 'R$ 50,00', 'Aceita, valor devolvido', 'Encerrada em 04/01/2027']], $this->rowsOf($this->marina));
    }

    public function test_after_ninety_days_it_leaves_the_list(): void
    {
        $card = $this->cardOf($this->marina);
        $this->refundPurchase($this->buy($card, 1000), 1000);

        $this->advance(90);
        $this->assertCount(1, $this->rowsOf($this->marina));
        $this->advance(1);
        $this->assertSame([], $this->rowsOf($this->marina));
    }

    /**
     * @return list<array{string, string, string, string}>
     */
    private function rowsOf(User $user): array
    {
        $rows = array_map(fn (array $row): array => [$row['what'], str_replace("\u{a0}", ' ', $row['amount']), $row['status'], $row['deadline']], Livewire::actingAs($user)->test(Index::class)->viewData('rows'));
        sort($rows);

        return $rows;
    }

    private function send(int $cents, string $request): PixPayment
    {
        return app(PixPaymentService::class)->send($this->walletOf($this->marina), $this->key, app(PixDirectoryService::class)->find($this->key)?->registrationId, $cents, PixOrigin::Key, $request, $this->confirmation());
    }

    private function contest(Card $card, int $cents): void
    {
        app(CardDisputeService::class)->open($this->buy($card, $cents), DisputeReason::NotReceived, $cents, '', $this->marina);
    }
}

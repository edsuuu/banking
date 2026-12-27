<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Domain\Audit\AuditAction;
use App\Domain\Cards\DisputeReason;
use App\Domain\Cards\DisputeStatus;
use App\Domain\Cards\PurchaseStatus;
use App\Models\AuditEvent;
use App\Models\Card;
use App\Models\CardPurchase;
use App\Models\User;
use App\Services\Cards\CardDisputeService;
use App\Services\Cards\CardInvoiceService;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithOperators;
use Tests\Corrida\Scenarios\Cards\UseCard;
use Tests\Feature\Cards\WithCards;

final class CardsTest extends RaceTestCase
{
    use WithBankInvariants;
    use WithCards;
    use WithOperators;

    private const int PROCESSES = 40;

    private User $marina;

    private Card $card;

    /**
     * Limite de R$ 5.000,00.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->marina = $this->holderWithAccount('Marina Costa', 1_000_000);
        $this->card = $this->cardOf($this->marina);
    }

    protected function assertPostConditions(): void
    {
        $this->assertBankInvariants();
    }

    public function test_forty_purchases_never_pass_the_limit(): void
    {
        $results = $this->use(['comprar'], $this->card->id, 30000);

        $this->assertEquals(['authorized' => 16, 'sem limite' => 24], $this->outcomes($results));
        $this->assertSame([480000, 40], [$this->used($this->card), CardPurchase::query()->count()]);
    }

    public function test_the_same_purchase_in_forty_processes_is_one(): void
    {
        $results = $this->use(['comprar'], $this->card->id, 30000, array_fill(0, self::PROCESSES, 'mesma'));

        $this->assertCount(1, array_unique(array_column($results, 'id')));
        $this->assertSame([30000, 1], [$this->used($this->card), CardPurchase::query()->count()]);
    }

    public function test_capturing_and_cancelling_together_leave_one_state(): void
    {
        $purchase = $this->authorizePurchase($this->card, 30000, 3);

        $outcomes = $this->outcomes($this->use(['confirmar', 'cancelar'], $purchase->id));

        $this->assertEquals($purchase->refresh()->status === PurchaseStatus::Captured
            ? ['confirmar' => 20, 'cancelar recusado' => 20]
            : ['cancelar' => 20, 'confirmar recusado' => 20], $outcomes);
        $this->assertSame($purchase->status === PurchaseStatus::Captured ? 30000 : 0, $this->used($this->card));
    }

    public function test_the_store_capturing_while_the_client_cancels_leaves_one_state(): void
    {
        $this->authorizePurchase($this->card, 1000);
        $purchase = $this->authorizePurchase($this->card, 30000, 3);

        $outcomes = $this->outcomes($this->use(['confirmar', 'cliente cancela'], $purchase->id));
        $wasCaptured = $purchase->refresh()->status === PurchaseStatus::Captured;

        $this->assertEquals($wasCaptured
            ? ['confirmar' => 20, 'cliente cancela recusado' => 20]
            : ['cliente cancela' => 20, 'confirmar recusado' => 20], $outcomes);
        $this->assertSame($wasCaptured ? [31000, 0] : [1000, 1], [$this->used($this->card), $this->cancellations()]);
    }

    public function test_the_store_and_the_client_cancelling_together_give_the_limit_back_once(): void
    {
        $this->authorizePurchase($this->card, 1000);
        $purchase = $this->authorizePurchase($this->card, 30000, 3);

        $this->assertEquals(['cancelar' => 20, 'cliente cancela' => 20], $this->outcomes($this->use(['cancelar', 'cliente cancela'], $purchase->id)));
        $this->assertSame([1000, 1], [$this->used($this->card), $this->cancellations()]);
    }

    public function test_forty_partial_refunds_never_pass_the_amount_of_the_purchase(): void
    {
        $purchase = $this->buy($this->card, 10000, 3);

        $outcomes = $this->outcomes($this->use(['estornar'], $purchase->id, 1500));

        $this->assertEquals(['estornar' => 6, 'estornar recusado' => 34], $outcomes);
        $this->assertSame([9000, 1000], [$purchase->refresh()->returned_cents, $this->used($this->card)]);
    }

    public function test_paying_the_same_invoice_in_forty_processes_takes_the_money_once(): void
    {
        $this->buy($this->card, 10000);
        $this->advance(31);

        $results = $this->use(['pagar'], $this->invoice($this->card, 1)->id);

        $this->assertCount(1, array_unique(array_column($results, 'id')));
        $this->assertSame([990000, 0], [$this->cents($this->marina), $this->used($this->card)]);
    }

    public function test_the_credit_is_received_once_even_with_forty_keys(): void
    {
        $purchase = $this->buy($this->card, 10000);
        $contested = $this->buy($this->card, 25000);
        $this->advance(31);
        app(CardInvoiceService::class)->pay($this->invoice($this->card, 1), $this->confirmation());
        $this->refundPurchase($purchase, 10000);
        app(CardDisputeService::class)->open($contested, DisputeReason::NotReceived, 25000, '', $this->marina);

        $this->assertEquals(['receber' => 1, 'receber recusado' => 39], $this->outcomes($this->use(['receber'], $this->card->id)));
        // O crédito provisório da compra contestada fica no cartão.
        $this->assertSame([975_000, 0], [$this->cents($this->marina), $this->used($this->card)]);
    }

    public function test_the_same_purchase_contested_in_forty_processes_is_one_dispute(): void
    {
        $purchase = $this->buy($this->card, 25000);

        $this->assertEquals(['contestar' => 1, 'contestar recusado' => 39], $this->outcomes($this->use(['contestar'], $purchase->id, 25000)));
        $this->assertSame([25000, 25000], [$purchase->refresh()->returned_cents, $this->used($this->card)]);
    }

    public function test_buying_and_contesting_in_forty_processes_never_passes_the_limit(): void
    {
        $results = $this->use(['comprar e contestar'], $this->card->id, 30000);

        $this->assertEquals(['contestada' => 16, 'sem limite' => 24], $this->outcomes($results));
        $this->assertSame([480000, 0], [$this->used($this->card), $this->card->balanceCents()]);
    }

    public function test_the_store_refunding_while_the_client_contests_never_passes_the_purchase(): void
    {
        $purchase = $this->buy($this->card, 10000);

        $outcomes = $this->outcomes($this->use(['estornar', 'contestar'], $purchase->id, 1500));

        // Cabem seis de R$ 15,00, sejam todos estornos ou um deles a contestação.
        $this->assertSame(6, ($outcomes['estornar'] ?? 0) + ($outcomes['contestar'] ?? 0));
        $this->assertLessThanOrEqual(1, $outcomes['contestar'] ?? 0);
        $this->assertSame(9000, $purchase->refresh()->returned_cents);
    }

    public function test_two_operators_and_the_deadline_leave_one_decision(): void
    {
        $this->operator();
        $dispute = app(CardDisputeService::class)->open($this->buy($this->card, 25000), DisputeReason::NotReceived, 25000, '', $this->marina);

        $outcomes = $this->outcomes($this->use(['a favor', 'contra', 'vencer'], $dispute->id));

        $this->assertSame(1, ($outcomes['a favor'] ?? 0) + ($outcomes['contra'] ?? 0) + ($outcomes['vencer'] ?? 0));
        $this->assertSame($dispute->refresh()->status === DisputeStatus::Lost ? 25000 : 0, $this->used($this->card));
    }

    private function cancellations(): int
    {
        return AuditEvent::query()->where('event', AuditAction::PurchaseCancelled)->count();
    }

    /**
     * @param  list<string>  $operations
     * @param  list<string>|null  $keys
     * @return list<array<string, mixed>>
     */
    private function use(array $operations, int $targetId, int $cents = 0, ?array $keys = null): array
    {
        return $this->race(UseCard::class, self::PROCESSES, [
            'operations' => $operations,
            'target_id' => $targetId,
            'cents' => $cents,
            'keys' => $keys ?? array_map(fn (int $index): string => "chave-{$index}", range(1, self::PROCESSES)),
        ]);
    }
}

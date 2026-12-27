<?php

declare(strict_types=1);

namespace Tests\Feature\Cards;

use App\Domain\Blocks\BlockType;
use App\Domain\Cards\DeclineReason;
use App\Domain\Cards\PurchaseStatus;
use App\Exceptions\Cards\CardException;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Models\Card;
use App\Models\CardInvoiceItem;
use App\Models\CardPurchase;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

final class CardPurchaseServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithBankInvariants;
    use WithCards;
    use WithOperators;

    private User $marina;

    private Card $card;

    /**
     * O cartão nasce com R$ 5.000,00 de limite. A fatura 1 fecha em 10/01 e vence em 17/01.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount('Marina Costa', 500000);
        $this->card = $this->cardOf($this->marina);
    }

    protected function assertPostConditions(): void
    {
        $this->assertBankInvariants();
    }

    public function test_authorized_takes_limit_and_cancelled_gives_it_back_without_touching_the_ledger(): void
    {
        $posted = LedgerTransaction::query()->count();
        $purchase = $this->authorizePurchase($this->card, 30000, 3);

        $this->assertSame([PurchaseStatus::Authorized, 30000], [$purchase->status, $this->used($this->card)]);
        $this->assertSame('2027-01-04', $purchase->authorized_on->toDateString());

        $cancelled = app(CardPurchaseService::class)->cancel($purchase);

        $this->assertSame([PurchaseStatus::Cancelled, 0], [$cancelled->status, $this->used($this->card)]);
        $this->assertSame([$posted, 0], [LedgerTransaction::query()->count(), CardInvoiceItem::query()->count()]);
        $this->assertRefused('já foi cancelada', fn () => app(CardPurchaseService::class)->capture($purchase));
    }

    #[DataProvider('declines')]
    public function test_a_declined_purchase_is_registered_with_the_reason(DeclineReason $reason): void
    {
        match ($reason) {
            DeclineReason::Limit => $this->authorizePurchase($this->card, 499901),
            DeclineReason::CardBlocked => app(CardService::class)->block($this->card, $this->marina),
            DeclineReason::OverdueInvoice => $this->letTheInvoiceExpire(),
            DeclineReason::AccountBlocked => $this->block($this->marina, BlockType::Outbound),
            DeclineReason::NotAuthorized => config(['fraud.screening' => true, 'fraud.hold_at' => 0]),
        };
        [$used, $posted] = [$this->used($this->card), LedgerTransaction::query()->count()];

        $purchase = $this->authorizePurchase($this->card, 100);

        $this->assertSame([PurchaseStatus::Declined, $reason], [$purchase->status, $purchase->decline_reason]);
        $this->assertSame([$used, $posted], [$this->used($this->card), LedgerTransaction::query()->count()]);
        $this->assertRefused('foi recusada', fn () => app(CardPurchaseService::class)->capture($purchase));
    }

    /**
     * @return array<string, array{DeclineReason}>
     */
    public static function declines(): array
    {
        return array_combine(array_column(DeclineReason::cases(), 'value'), array_map(fn (DeclineReason $reason): array => [$reason], DeclineReason::cases()));
    }

    public function test_the_whole_limit_can_be_used_and_not_a_cent_more(): void
    {
        $this->assertSame(PurchaseStatus::Declined, $this->authorizePurchase($this->card, 500001)->status);
        $this->assertSame(PurchaseStatus::Authorized, $this->authorizePurchase($this->card, 500000)->status);
        $this->assertSame(PurchaseStatus::Declined, $this->authorizePurchase($this->card, 1)->status);
    }

    #[DataProvider('installments')]
    public function test_captured_it_posts_once_and_each_installment_goes_to_its_invoice(int $cents, int $first, int $last): void
    {
        $purchase = $this->authorizePurchase($this->card, $cents, 3);
        $captured = app(CardPurchaseService::class)->capture($purchase);
        app(CardPurchaseService::class)->capture($purchase);

        $transaction = LedgerTransaction::query()->where('kind', 'card_purchase')->sole();
        $this->assertSame([$this->card->ledgerCode() => -$cents, 'settlement' => $cents], $this->legsOf($transaction));
        $this->assertSame([PurchaseStatus::Captured, $transaction->id], [$captured->status, $captured->capture_transaction_id]);
        $this->assertSame([1 => [$first], 2 => [$first], 3 => [$last]], $this->invoiceLines($this->card));
        $this->assertSame(['open', 'scheduled', 'scheduled'], array_map(fn (int $number): string => $this->invoice($this->card, $number)->status->value, [1, 2, 3]));
        $this->assertSame(['2027-03-10', '2027-03-17'], [$this->invoice($this->card, 3)->closes_on->toDateString(), $this->invoice($this->card, 3)->due_on->toDateString()]);
        $this->assertSame($cents, $this->used($this->card));
        $this->assertRefused('já foi confirmada', fn () => app(CardPurchaseService::class)->cancel($purchase));
    }

    /**
     * @return array<string, array{int, int, int}>
     */
    public static function installments(): array
    {
        return ['R$ 300,00' => [30000, 10000, 10000], 'R$ 100,00' => [10000, 3333, 3334]];
    }

    public function test_a_block_after_the_authorization_does_not_stop_the_capture(): void
    {
        $purchase = $this->authorizePurchase($this->card, 1000);
        app(CardService::class)->block($this->card, $this->marina);
        $this->block($this->marina, BlockType::Total);

        $this->assertSame(PurchaseStatus::Captured, app(CardPurchaseService::class)->capture($purchase)->status);
    }

    public function test_an_authorization_nobody_captures_is_gone_on_the_eighth_day(): void
    {
        $purchase = $this->authorizePurchase($this->card, 30000);

        $this->advance(7);
        $this->assertSame([PurchaseStatus::Authorized, 30000], [$purchase->refresh()->status, $this->used($this->card)]);

        $this->advance(1);
        $this->assertSame([PurchaseStatus::Expired, 0], [$purchase->refresh()->status, $this->used($this->card)]);
        $this->assertRefused('venceu', fn () => app(CardPurchaseService::class)->capture($purchase));
    }

    public function test_the_same_key_is_one_purchase_and_other_data_is_refused(): void
    {
        $first = $this->authorizePurchase($this->card, 1000, 1, 'mesma');
        app(CardService::class)->block($this->card, $this->marina);

        $this->assertTrue($first->is($this->authorizePurchase($this->card, 1000, 1, 'mesma')));
        $this->assertSame(1000, $this->used($this->card));

        $this->expectException(IdempotencyConflictException::class);
        $this->authorizePurchase($this->card, 1001, 1, 'mesma');
    }

    #[DataProvider('badRequests')]
    public function test_amount_and_installments_have_limits(int $cents, int $installments): void
    {
        $this->assertRefused('', fn () => $this->authorizePurchase($this->card, $cents, $installments));
        $this->assertSame(0, CardPurchase::query()->count());
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function badRequests(): array
    {
        return ['zero' => [0, 1], 'negativo' => [-100, 1], 'sem parcela' => [100, 0], 'treze parcelas' => [100000, 13], 'parcela sem centavo' => [2, 3]];
    }

    private function letTheInvoiceExpire(): void
    {
        $this->buy($this->card, 10000);
        $this->advance(14);
        $this->assertSame('overdue', $this->invoice($this->card, 1)->status->value);
    }

    public function test_paying_the_overdue_invoice_opens_the_card_again(): void
    {
        $this->letTheInvoiceExpire();
        app(CardInvoiceService::class)->pay($this->invoice($this->card, 1), $this->confirmation());

        $this->assertSame(PurchaseStatus::Authorized, $this->authorizePurchase($this->card, 100)->status);
    }

    private function assertRefused(string $message, callable $run): void
    {
        try {
            $run();
        } catch (CardException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail('A operação deveria ser recusada.');
    }
}

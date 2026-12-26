<?php

declare(strict_types=1);

namespace Tests\Feature\Cards;

use App\Domain\Blocks\BlockType;
use App\Domain\Cards\CardStatus;
use App\Exceptions\Blocks\AccountBlockedException;
use App\Exceptions\Cards\CardException;
use App\Models\AuditEvent;
use App\Models\Card;
use App\Models\User;
use App\Services\Cards\CardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ReadsLogs;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

final class CardServiceTest extends TestCase
{
    use ReadsLogs;
    use RefreshDatabase;
    use WithCards;
    use WithOperators;

    private User $marina;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount();
    }

    public function test_an_account_has_one_card_and_it_starts_active_with_an_open_invoice(): void
    {
        $card = $this->cardOf($this->marina);

        $this->assertTrue($card->is($this->cardOf($this->marina)));
        $this->assertSame([CardStatus::Active, 500000, 0], [$card->status, $card->limit_cents, $card->used_cents]);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $card->last4);
        $this->assertSame(['2027-01-10', '2027-01-17'], [$card->openInvoice()->closes_on->toDateString(), $card->openInvoice()->due_on->toDateString()]);
        $this->assertSame(1, AuditEvent::query()->where('event', 'card.created')->count());
    }

    public function test_an_account_that_cannot_spend_does_not_get_new_credit(): void
    {
        $this->block($this->marina, BlockType::Outbound);

        $this->assertThrows(fn () => $this->cardOf($this->marina), AccountBlockedException::class);
        $this->assertSame(0, Card::query()->count());
    }

    public function test_blocking_and_unblocking_are_in_the_trail_with_the_four_digits_only(): void
    {
        $card = $this->cardOf($this->marina);
        $service = app(CardService::class);

        $service->block($card, $this->marina);
        $this->assertThrows(fn () => $service->block($card, $this->marina), CardException::class);
        $service->unblock($card, $this->marina, $this->confirmation());
        $this->assertThrows(fn () => $service->unblock($card, $this->marina, $this->confirmation()), CardException::class);

        $this->assertSame(CardStatus::Active, $card->refresh()->status);
        $events = AuditEvent::query()->whereIn('event', ['card.blocked', 'card.unblocked'])->oldest('id')->get();
        $this->assertSame(['card.blocked', 'card.unblocked'], $events->pluck('event')->all());

        foreach ([['active', 'blocked'], ['blocked', 'active']] as $index => [$before, $after]) {
            $this->assertSame([$this->marina->id, $card->wallet_id], [$events[$index]->actor_id, $events[$index]->wallet_id]);
            $this->assertSame(['last4' => $card->last4, 'status' => $before], json_decode($events[$index]->before, true));
            $this->assertSame(['last4' => $card->last4, 'status' => $after], json_decode($events[$index]->after, true));
        }
    }

    public function test_there_is_no_column_for_the_whole_number_nor_for_the_code(): void
    {
        $columns = [];

        foreach (['cards', 'card_purchases', 'card_invoices', 'card_invoice_items', 'card_refunds'] as $table) {
            $columns = [...$columns, ...Schema::getColumnListing($table)];
        }

        $this->assertContains('last4', $columns);
        $this->assertSame([], array_values(preg_grep('/pan|cvv|cvc|security_code|card_number|full|expir/', $columns) ?: []));
    }

    public function test_the_card_channel_tells_what_happened_without_the_name_of_the_store(): void
    {
        $this->captureLogs();
        $card = $this->cardOf($this->marina);
        $purchase = $this->buy($card, 30000);
        $this->refundPurchase($purchase, 10000);
        $this->authorizePurchase($card, 9999999);

        $lines = $this->logged('cards');
        $this->assertSame(['authorized', 'captured', null, 'declined'], array_map(fn (array $line): ?string => $line['context']['status'] ?? null, $lines));
        $this->assertSame(['INFO', 'INFO', 'INFO', 'WARNING'], array_column($lines, 'level_name'));
        $this->assertStringNotContainsString('Mercado', json_encode($lines, JSON_THROW_ON_ERROR));
    }
}

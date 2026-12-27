<?php

declare(strict_types=1);

namespace Tests\Feature\Cards;

use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\BlockType;
use App\Domain\Cards\DisputeReason;
use App\Domain\Cards\DisputeStatus;
use App\Exceptions\Wallet\WalletException;
use App\Models\AuditEvent;
use App\Models\Card;
use App\Models\CardDispute;
use App\Models\CardPurchase;
use App\Models\User;
use App\Services\Cards\CardDisputeService;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithDatabaseSnapshot;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

final class CardDisputeServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithBankInvariants;
    use WithCards;
    use WithDatabaseSnapshot;
    use WithOperators;

    private User $marina;

    private Card $card;

    /**
     * O cartão nasce com R$ 5.000,00 de limite. A fatura 1 fecha em 10/01.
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

    public function test_opening_gives_a_provisional_credit_on_the_open_invoice(): void
    {
        $purchase = $this->paidPurchase();
        $dispute = $this->dispute($purchase, description: '  A cadeira nunca chegou  ');

        $this->assertMatchesRegularExpression('/^CTC-\d{6}-[A-Z]{6}$/', $dispute->protocol);
        $this->assertSame([DisputeStatus::Open, 25000, 'A cadeira nunca chegou', '2027-02-10'], [$dispute->status, $dispute->amount_cents, $dispute->description, $dispute->due_on->toDateString()]);
        $this->assertSame([$this->card->ledgerCode() => 25000, 'disputes_provisional' => -25000], $this->legsOf($dispute->provisional));
        $this->assertSame([25000, -25000, 25000], [$this->receivable($this->card), $this->used($this->card), $purchase->refresh()->returned_cents]);
        $this->assertSame([1 => [25000, -25000], 2 => [-25000]], $this->invoiceLines($this->card));

        $event = AuditEvent::query()->where('event', AuditAction::DisputeOpened)->sole();
        $this->assertSame([$this->marina->id, $this->card->wallet_id, 'Não recebi o que comprei'], [$event->actor_id, $event->wallet_id, $event->reason]);
        $this->assertStringNotContainsString('cadeira', $event->after);
    }

    /**
     * @param  array<string, int>  $legs
     */
    #[DataProvider('outcomes')]
    public function test_each_outcome_leaves_the_provisional_account_at_zero(DisputeStatus $status, array $legs, int $receivable): void
    {
        $dispute = $this->dispute($this->paidPurchase());

        match ($status) {
            DisputeStatus::Won => $this->accept($dispute),
            DisputeStatus::Lost => $this->reject($dispute),
            default => $this->advance(31),
        };

        $dispute->refresh();
        $legs = array_combine(array_map(fn (string $code): string => $code === 'card' ? $this->card->ledgerCode() : $code, array_keys($legs)), $legs);
        ksort($legs);
        $this->assertSame([$status, $legs], [$dispute->status, $this->legsOf($dispute->result)]);
        $this->assertSame([0, $receivable], [$this->balanceOfAccount('disputes_provisional'), $this->receivable($this->card)]);
        $this->assertSame($status === DisputeStatus::WonByTimeout ? -25000 : 0, $this->balanceOfAccount('dispute_losses'));

        $event = AuditEvent::query()->where('event', AuditAction::DisputeDecided)->sole();
        $this->assertSame($status === DisputeStatus::WonByTimeout, is_null($event->actor_id));
        $this->assertStringContainsString($status->value, $event->after);
    }

    /**
     * @return array<string, array{DisputeStatus, array<string, int>, int}>
     */
    public static function outcomes(): array
    {
        return [
            'ganha' => [DisputeStatus::Won, ['disputes_provisional' => 25000, 'settlement' => -25000], 25000],
            'perde' => [DisputeStatus::Lost, ['card' => -25000, 'disputes_provisional' => 25000], 0],
            'prazo vencido' => [DisputeStatus::WonByTimeout, ['disputes_provisional' => 25000, 'dispute_losses' => -25000], 25000],
        ];
    }

    public function test_lost_with_the_invoice_paid_charges_the_open_one_and_reverses_the_credit(): void
    {
        $purchase = $this->paidPurchase();
        $dispute = $this->dispute($purchase);
        app(CardInvoiceService::class)->receiveCredit($this->card, 'recebe');
        $this->authorizePurchase($this->card, 500000);

        $this->reject($dispute);

        $this->assertSame($dispute->provisional_transaction_id, $dispute->refresh()->result?->reverses_id);
        $this->assertSame([25000, -25000], $this->invoiceLines($this->card)[1]);
        $this->assertSame([-25000, 25000, 25000], $this->invoiceLines($this->card)[2]);
        $this->assertSame([0, 525000], [$purchase->refresh()->returned_cents, $this->used($this->card)]);
    }

    public function test_the_deadline_day_still_counts_and_the_next_one_pays_the_client(): void
    {
        $dispute = $this->dispute($this->paidPurchase());

        $this->advance(30);
        $this->assertSame(DisputeStatus::Open, $dispute->refresh()->status);

        $this->advance(1);
        $this->assertSame([DisputeStatus::WonByTimeout, null, 'prazo vencido'], [$dispute->refresh()->status, $dispute->decided_by, $dispute->decision_note]);
    }

    public function test_dispute_and_refund_share_what_is_left_of_the_purchase(): void
    {
        $purchase = $this->buy($this->card, 30000, 3);
        $dispute = $this->dispute($purchase, 20000);

        $this->assertRefused('Resta R$ 100,00', fn () => $this->refundPurchase($purchase, 10001));
        $this->refundPurchase($purchase, 10000);
        $this->assertRefused('está em contestação', fn () => $this->refundPurchase($purchase, 1));
        // O estorno sai da última parcela, como sairia sem a contestação, que é um crédito só na fatura aberta.
        $this->assertSame([1 => [10000, -20000], 2 => [10000], 3 => [10000, -10000]], $this->invoiceLines($this->card));

        $this->reject($dispute);
        $this->refundPurchase($purchase, 20000);
        $this->assertSame([1 => [10000, -20000, 20000, -10000], 2 => [10000, -10000], 3 => [10000, -10000]], $this->invoiceLines($this->card));
    }

    public function test_only_what_is_left_can_be_disputed(): void
    {
        $purchase = $this->buy($this->card, 30000);
        $this->refundPurchase($purchase, 10000);
        $everything = $this->snapshot();

        foreach ([0, -1, 20001] as $cents) {
            $this->assertRefused('até R$ 200,00', fn () => $this->dispute($purchase, $cents));
        }

        $this->assertRefused('até 500 caracteres', fn () => $this->dispute($purchase, description: str_repeat('a', 501)));
        $this->assertSame($everything, $this->snapshot());
        $this->assertSame(20000, $this->dispute($purchase, 20000)->amount_cents);
    }

    /**
     * @param  Closure(self): CardPurchase  $prepare
     */
    #[DataProvider('refusals')]
    public function test_what_cannot_be_disputed_says_why(string $message, Closure $prepare): void
    {
        $purchase = $prepare($this);
        $everything = $this->snapshot();

        $this->assertRefused($message, fn () => $this->dispute($purchase, 100));
        $this->assertSame($everything, $this->snapshot());
    }

    /**
     * @return array<string, array{string, Closure(self): CardPurchase}>
     */
    public static function refusals(): array
    {
        return [
            'não confirmada' => ['espera a loja confirmar', fn (self $test): CardPurchase => $test->authorizePurchase($test->card, 1000)],
            'cancelada' => ['já foi cancelada', fn (self $test): CardPurchase => app(CardPurchaseService::class)->cancel($test->authorizePurchase($test->card, 1000))],
            'estornada inteira' => ['já foi estornada inteira', function (self $test): CardPurchase {
                $purchase = $test->buy($test->card, 1000);
                $test->refundPurchase($purchase, 1000);

                return $purchase;
            }],
            'já contestada' => ['já foi contestada, no protocolo CTC-', function (self $test): CardPurchase {
                $purchase = $test->buy($test->card, 1000);
                $test->reject($test->dispute($purchase));

                return $purchase;
            }],
            'depois de 90 dias' => ['prazo de 90 dias', function (self $test): CardPurchase {
                $purchase = $test->buy($test->card, 1000);
                $test->advance(91);

                return $purchase;
            }],
        ];
    }

    public function test_the_ninetieth_day_still_opens_and_a_block_does_not_stop_it(): void
    {
        $purchase = $this->buy($this->card, 1000);
        $this->advance(90);
        app(CardService::class)->block($this->card, $this->marina);
        $this->block($this->marina, BlockType::Total);

        $this->assertSame(DisputeStatus::Open, $this->dispute($purchase)->status);
    }

    public function test_the_second_decision_and_the_decision_of_who_is_in_the_case_are_refused(): void
    {
        $dispute = $this->dispute($this->paidPurchase());
        $this->assertRefused('sua própria conta', fn () => $this->accept($dispute, $this->marina));
        $this->accept($dispute);
        $everything = $this->snapshot(['card_disputes', 'ledger_entries', 'cards', 'card_purchases', 'card_invoice_items', 'audit_events']);

        foreach (['accept', 'reject'] as $decision) {
            $this->assertRefused('já foi decidida', fn () => $this->{$decision}($dispute));
        }

        $this->assertRefused('já foi decidida', fn () => app(CardDisputeService::class)->expire($dispute));
        $this->assertSame($everything, $this->snapshot(array_keys($everything)));
    }

    /**
     * Compra de R$ 250,00 à vista, com a fatura já paga.
     */
    private function paidPurchase(): CardPurchase
    {
        $purchase = $this->buy($this->card, 25000);
        $this->advance(7);
        app(CardInvoiceService::class)->pay($this->invoice($this->card, 1), $this->confirmation());

        return $purchase;
    }

    private function dispute(CardPurchase $purchase, ?int $cents = null, string $description = ''): CardDispute
    {
        return app(CardDisputeService::class)->open($purchase, DisputeReason::NotReceived, $cents ?? $purchase->refresh()->refundableCents(), $description, $this->marina);
    }

    private function accept(CardDispute $dispute, ?User $operator = null): void
    {
        app(CardDisputeService::class)->accept($dispute, 'Loja não provou a entrega', $operator ?? $this->operator('Olga '.Str::random(4)), $this->justConfirmed());
    }

    private function reject(CardDispute $dispute): void
    {
        app(CardDisputeService::class)->reject($dispute, 'Loja provou a entrega', $this->operator('Olga '.Str::random(4)), $this->justConfirmed());
    }

    /**
     * @param  Closure(): mixed  $run
     */
    private function assertRefused(string $message, Closure $run): void
    {
        try {
            $run();
        } catch (WalletException $exception) {
            $this->assertStringContainsString($message, str_replace("\u{a0}", ' ', $exception->getMessage()));

            return;
        }

        $this->fail('A operação deveria ser recusada.');
    }
}

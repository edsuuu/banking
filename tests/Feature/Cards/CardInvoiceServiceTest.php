<?php

declare(strict_types=1);

namespace Tests\Feature\Cards;

use App\Domain\Cards\InvoiceStatus;
use App\Domain\Cards\PurchaseStatus;
use App\Exceptions\Cards\CardException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\Card;
use App\Models\CardInvoiceItem;
use App\Models\CardRefund;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithBankInvariants;
use Tests\TestCase;

/**
 * Pagamento, fechamento, crédito e estorno: tudo que mexe em fatura.
 */
final class CardInvoiceServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithBankInvariants;
    use WithCards;

    private User $marina;

    private Card $card;

    private CardInvoiceService $invoices;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount('Marina Costa', 500000);
        $this->card = $this->cardOf($this->marina);
        $this->invoices = app(CardInvoiceService::class);
    }

    protected function assertPostConditions(): void
    {
        $this->assertBankInvariants();
    }

    public function test_the_five_steps_of_the_plan_cent_by_cent(): void
    {
        $purchase = $this->authorizePurchase($this->card, 30000, 3);
        $this->assertStep(receivable: 0, customer: 500000, used: 30000);

        $purchase = app(CardPurchaseService::class)->capture($purchase);
        $this->assertStep(receivable: -30000, customer: 500000, used: 30000);

        $this->advance(6);
        $payment = $this->invoices->pay($this->invoice($this->card, 1), $this->confirmation());
        $this->assertSame([$this->card->ledgerCode() => 10000, "customer:{$this->card->wallet_id}" => -10000], $this->legsOf($payment));
        $this->assertStep(receivable: -20000, customer: 490000, used: 20000);

        $refund = $this->refundPurchase($purchase, 30000);
        $this->assertSame([$this->card->ledgerCode() => 30000, 'settlement' => -30000], $this->legsOf($refund->transaction));
        $this->assertStep(receivable: 10000, customer: 490000, used: -10000);

        $received = $this->invoices->receiveCredit($this->card, 'recebe');
        $this->assertSame([$this->card->ledgerCode() => -10000, "customer:{$this->card->wallet_id}" => 10000], $this->legsOf($received));
        $this->assertStep(receivable: 0, customer: 500000, used: 0);

        $this->assertSame([1 => [10000, -10000], 2 => [10000, -10000, -10000, 10000], 3 => [10000, -10000]], $this->invoiceLines($this->card));
        $this->assertSame([InvoiceStatus::Paid, InvoiceStatus::Open, InvoiceStatus::Scheduled], array_map(fn (int $number): InvoiceStatus => $this->invoice($this->card, $number)->status, [1, 2, 3]));
    }

    public function test_a_partial_refund_goes_from_the_last_installment_and_the_rest_has_a_ceiling(): void
    {
        $purchase = $this->buy($this->card, 30000, 3);
        $this->advance(6);

        $this->refundPurchase($purchase, 15000);
        $this->assertSame([1 => [10000], 2 => [10000, -5000], 3 => [10000, -10000]], $this->invoiceLines($this->card));

        $this->assertRefused('Resta R$ 150,00', fn () => $this->refundPurchase($purchase, 20000));
        $this->assertSame([15000, 1], [$purchase->refresh()->returned_cents, CardRefund::query()->count()]);

        // O resto cai na parcela 2, ainda aberta, e na 1, já fechada: esta vira crédito na aberta, e a fechada não muda.
        $this->refundPurchase($purchase, 15000);
        $this->assertSame([1 => [10000], 2 => [10000, -5000, -5000, -10000], 3 => [10000, -10000]], $this->invoiceLines($this->card));
        $this->assertStep(receivable: 0, customer: 500000, used: 0);
        $this->assertRefused('inteira', fn () => $this->refundPurchase($purchase, 1));
    }

    public function test_the_same_refund_twice_counts_once(): void
    {
        $purchase = $this->buy($this->card, 30000);

        $this->assertTrue($this->refundPurchase($purchase, 20000, 'mesma')->is($this->refundPurchase($purchase, 20000, 'mesma')));
        $this->assertSame([20000, 10000], [$purchase->refresh()->returned_cents, $this->used($this->card)]);
    }

    public function test_only_a_captured_purchase_is_refunded(): void
    {
        $this->assertRefused('confirmada', fn () => $this->refundPurchase($this->authorizePurchase($this->card, 1000), 1000));
        $this->assertRefused('confirmada', fn () => $this->refundPurchase($this->authorizePurchase($this->card, 9999999), 1000));
    }

    public function test_an_invoice_that_closes_in_credit_is_paid_and_the_credit_follows(): void
    {
        $purchase = $this->buy($this->card, 10000);
        $this->advance(6);
        $this->invoices->pay($this->invoice($this->card, 1), $this->confirmation());
        $this->refundPurchase($purchase, 10000);

        $this->advance(31);

        $this->assertSame([InvoiceStatus::Paid, InvoiceStatus::Open], [$this->invoice($this->card, 2)->status, $this->invoice($this->card, 3)->status]);
        $this->assertSame([1 => [10000, -10000], 2 => [-10000, 10000], 3 => [-10000]], $this->invoiceLines($this->card));

        $this->invoices->receiveCredit($this->card, 'recebe');
        $this->invoices->receiveCredit($this->card, 'recebe');
        $this->assertStep(receivable: 0, customer: 500000, used: 0);
        $this->assertRefused('Não há crédito', fn () => $this->invoices->receiveCredit($this->card, 'outra'));
    }

    /**
     * Sem esta recusa, a pessoa compraria com o crédito e depois o levaria: o uso passaria do limite.
     */
    public function test_credit_that_holds_a_purchase_is_not_received(): void
    {
        $purchase = $this->buy($this->card, 10000);
        $this->advance(6);
        $this->invoices->pay($this->invoice($this->card, 1), $this->confirmation());
        $this->refundPurchase($purchase, 10000);
        $waiting = $this->authorizePurchase($this->card, 510000);
        $this->assertSame([PurchaseStatus::Authorized, 500000], [$waiting->status, $this->used($this->card)]);

        $this->assertRefused('esperando confirmação', fn () => $this->invoices->receiveCredit($this->card, 'recebe'));
        $this->assertStep(receivable: 10000, customer: 490000, used: 500000);

        app(CardPurchaseService::class)->cancel($waiting);
        $this->invoices->receiveCredit($this->card, 'recebe');
        $this->assertStep(receivable: 0, customer: 500000, used: 0);
    }

    public function test_an_empty_invoice_closes_as_paid_and_the_day_of_closing_already_buys_in_the_next(): void
    {
        $this->advance(6);
        $this->assertSame([InvoiceStatus::Paid, InvoiceStatus::Open], [$this->invoice($this->card, 1)->status, $this->invoice($this->card, 2)->status]);

        $this->buy($this->card, 5000);
        $this->assertSame([1 => [], 2 => [5000]], $this->invoiceLines($this->card));
    }

    public function test_a_card_asked_for_on_the_closing_day_starts_with_the_next_month(): void
    {
        $this->advance(6);

        $this->assertSame('2027-02-10', $this->invoice($this->cardOf($this->holderWithAccount('Bruno Dias')), 1)->closes_on->toDateString());
    }

    public function test_the_routine_marks_overdue_the_day_after_the_due_date(): void
    {
        $this->buy($this->card, 10000);
        $this->advance(6);
        $this->assertSame(InvoiceStatus::Closed, $this->invoice($this->card, 1)->status);

        $this->advance(7);
        $this->assertSame(InvoiceStatus::Closed, $this->invoice($this->card, 1)->status);

        $this->advance(1);
        $this->assertSame(InvoiceStatus::Overdue, $this->invoice($this->card, 1)->status);
    }

    public function test_the_routine_twice_on_the_same_day_and_many_days_at_once_end_the_same(): void
    {
        $this->buy($this->card, 30000, 3);
        $this->advance(70);
        $lines = $this->invoiceLines($this->card);
        $this->artisan('bank:run-day')->assertExitCode(0);

        $this->assertSame([1 => [10000], 2 => [10000], 3 => [10000], 4 => []], $lines);
        $this->assertSame($lines, $this->invoiceLines($this->card));
        $this->assertSame([InvoiceStatus::Overdue, InvoiceStatus::Overdue, InvoiceStatus::Closed, InvoiceStatus::Open], array_map(fn (int $number): InvoiceStatus => $this->invoice($this->card, $number)->status, [1, 2, 3, 4]));
    }

    public function test_paying_twice_takes_the_money_once_and_only_a_closed_invoice_is_paid(): void
    {
        $this->buy($this->card, 10000);
        $this->assertRefused('ainda não fechou', fn () => $this->invoices->pay($this->invoice($this->card, 1), $this->confirmation()));

        $this->advance(6);
        $first = $this->invoices->pay($this->invoice($this->card, 1), $this->confirmation());
        $this->assertSame($first->id, $this->invoices->pay($this->invoice($this->card, 1), $this->confirmation())->id);
        $this->assertStep(receivable: 0, customer: 490000, used: 0);
        $this->assertSame($first->id, $this->invoice($this->card, 1)->paid_transaction_id);
    }

    public function test_without_balance_nothing_changes(): void
    {
        $this->buy($this->card, 10000);
        $this->advance(6);
        $this->emptyAccount($this->marina);
        $posted = LedgerTransaction::query()->count();

        try {
            $this->invoices->pay($this->invoice($this->card, 1), $this->confirmation());
            $this->fail('Pagou sem saldo.');
        } catch (InsufficientBalanceException) {
            $this->assertSame([$posted, InvoiceStatus::Closed, 1], [LedgerTransaction::query()->count(), $this->invoice($this->card, 1)->status, CardInvoiceItem::query()->count()]);
        }
    }

    public function test_an_invoice_line_is_never_changed_nor_deleted(): void
    {
        $this->buy($this->card, 10000);

        foreach ([fn () => DB::table('card_invoice_items')->update(['amount_cents' => 1]), fn () => DB::table('card_invoice_items')->delete()] as $change) {
            try {
                DB::transaction($change);
                $this->fail('A linha da fatura mudou.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('card_invoice_items', $exception->getMessage());
            }
        }

        $this->assertSame([1 => [10000]], $this->invoiceLines($this->card));
    }

    private function assertStep(int $receivable, int $customer, int $used): void
    {
        $this->assertSame(['card_receivable' => $receivable, 'customer' => $customer, 'used' => $used], [
            'card_receivable' => $this->receivable($this->card),
            'customer' => $this->cents($this->marina),
            'used' => $this->used($this->card),
        ]);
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

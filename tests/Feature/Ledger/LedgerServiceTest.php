<?php

declare(strict_types=1);

namespace Tests\Feature\Ledger;

use App\Domain\Ledger\AccountKind;
use App\Domain\Ledger\Posting;
use App\Domain\Money;
use App\Exceptions\Ledger\AccountNotOpenException;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Exceptions\Wallet\TransactionTypeNotFoundException;
use App\Exceptions\Wallet\WalletException;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Services\Ledger\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\Concerns\WithLedgerAccounts;
use Tests\TestCase;

final class LedgerServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithLedgerAccounts;

    private LedgerService $ledger;

    private string $ana;

    private string $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ledger = app(LedgerService::class);
        $this->ana = $this->openAccount(10000);
        $this->bruno = $this->openAccount();
    }

    public function test_writes_both_sides_with_the_running_balance(): void
    {
        $transaction = $this->transfer('transferencia-1', 2500);

        $this->assertTrue($transaction->wasRecentlyCreated);
        $this->assertSame(now()->toDateString(), $transaction->business_date->toDateString());
        $this->assertSame([[-2500, 7500, 'Transferência enviada'], [2500, 2500, 'Transferência recebida']], $transaction->entries
            ->sortBy('amount_cents')
            ->map(fn (LedgerEntry $entry): array => [$entry->amount_cents, $entry->balance_after_cents, $entry->memo])
            ->values()
            ->all());
        $this->assertSame([7500, 2500], [$this->balance($this->ana), $this->balance($this->bruno)]);
    }

    public function test_the_customer_comes_before_the_bank_even_when_opened_later(): void
    {
        $deposit = $this->ledger->post('deposito-1', 'deposit', (new Posting)->debit('settlement', 100, 'Depósito')->credit($this->bruno, 100, 'Depósito'));

        $this->assertSame([$this->bruno, 'settlement'], $deposit->entries->sortBy('id')->map(fn (LedgerEntry $entry): string => $entry->account->code)->values()->all());
    }

    public function test_repeating_the_same_key_returns_the_original_and_moves_nothing(): void
    {
        $original = $this->transfer('transferencia-1', 2500);
        $repeated = $this->transfer('transferencia-1', 2500);

        $this->assertTrue($original->is($repeated));
        $this->assertFalse($repeated->wasRecentlyCreated);
        $this->assertSame([7500, 2500], [$this->balance($this->ana), $this->balance($this->bruno)]);
        $this->assertSame(1, LedgerTransaction::query()->where('idempotency_key', 'transferencia-1')->count());
    }

    public function test_the_same_key_with_another_amount_is_refused(): void
    {
        $this->transfer('transferencia-1', 2500);

        $this->expectException(IdempotencyConflictException::class);
        $this->expectExceptionMessage('Esta operação já foi feita com outros dados.');

        $this->transfer('transferencia-1', 2600);
    }

    public function test_the_same_key_with_other_request_data_is_refused(): void
    {
        $this->deposit('deposito-2', $this->ana, 100, ['bank' => '001']);
        $this->deposit('deposito-2', $this->ana, 100, ['bank' => '001']);

        $this->expectException(IdempotencyConflictException::class);

        $this->deposit('deposito-2', $this->ana, 100, ['bank' => '260']);
    }

    public function test_a_blank_key_never_enters(): void
    {
        $this->assertRefused(InvalidArgumentException::class, fn (): LedgerTransaction => $this->transfer('  ', 100));
        $this->assertRefused(InvalidArgumentException::class, fn (): LedgerTransaction => $this->transfer('transfer:12: ', 100));
    }

    public function test_an_unbalanced_posting_never_enters(): void
    {
        $this->assertRefused(InvalidArgumentException::class, fn (): LedgerTransaction => $this->ledger->post(
            'torta',
            'transfer_out',
            (new Posting)->debit($this->ana, 100, 'Saída')->credit($this->bruno, 99, 'Entrada'),
        ));
    }

    public function test_an_unknown_kind_never_enters(): void
    {
        $this->assertRefused(TransactionTypeNotFoundException::class, fn (): LedgerTransaction => $this->ledger->post(
            'tipo-errado',
            'tipo_que_nao_existe',
            (new Posting)->debit($this->ana, 100, 'Saída')->credit($this->bruno, 100, 'Entrada'),
        ));
    }

    public function test_more_than_the_balance_is_refused_and_undoes_everything(): void
    {
        $this->assertRefused(InsufficientBalanceException::class, fn (): LedgerTransaction => $this->transfer('alta', 10001));

        $this->transfer('alta', 10000);

        $this->assertSame(0, $this->balance($this->ana));
    }

    public function test_a_credit_above_the_highest_balance_is_refused_and_undoes_everything(): void
    {
        $this->deposit('quase-cheia', $this->bruno, Money::MAX_CENTS - 1);

        $this->assertRefused(WalletException::class, fn (): LedgerTransaction => $this->transfer('dois', 2), 'saldo máximo');
        $this->assertRefused(WalletException::class, fn (): LedgerTransaction => $this->deposit('maior', $this->bruno, Money::MAX_CENTS), 'saldo máximo');

        $this->transfer('um', 1);

        $this->assertSame([9999, Money::MAX_CENTS], [$this->balance($this->ana), $this->balance($this->bruno)]);
    }

    public function test_an_internal_account_has_no_highest_balance(): void
    {
        $this->deposit('cheia-1', $this->bruno, Money::MAX_CENTS);
        $this->deposit('cheia-2', $this->openAccount(), Money::MAX_CENTS);

        $this->assertSame(-2 * Money::MAX_CENTS - 10000, $this->balance('settlement'));
    }

    public function test_money_never_reaches_a_customer_without_an_open_account(): void
    {
        $this->assertRefused(AccountNotOpenException::class, fn (): LedgerTransaction => $this->ledger->post(
            'sem-conta',
            'transfer_out',
            (new Posting)->debit($this->ana, 100, 'Saída')->credit('customer:999', 100, 'Entrada'),
        ));
    }

    public function test_an_internal_account_is_born_on_first_use(): void
    {
        $this->ledger->post('taxa-1', 'fee', (new Posting)
            ->debit($this->ana, 300, 'Taxa')
            ->credit('admin_fee_income', 300, 'Taxa'));

        $account = LedgerAccount::query()->where('code', 'admin_fee_income')->sole();

        $this->assertSame(AccountKind::AdminFeeIncome, $account->kind);
        $this->assertTrue($account->allow_negative);
        $this->assertSame(300, $account->balance_cents);
    }

    public function test_a_reversal_is_a_new_transaction_that_points_to_the_original(): void
    {
        $original = $this->transfer('transferencia-1', 2500);

        $reversal = $this->ledger->post('estorno-1', 'refund', (new Posting)
            ->debit($this->bruno, 2500, 'Estorno')
            ->credit($this->ana, 2500, 'Estorno'), reversesId: $original->id);

        $this->assertTrue($reversal->reverses->is($original));
        $this->assertSame([10000, 0], [$this->balance($this->ana), $this->balance($this->bruno)]);
    }

    public function test_a_failure_after_the_posting_undoes_it_too(): void
    {
        $this->assertRefused(RuntimeException::class, fn (): mixed => DB::transaction(function (): void {
            $this->transfer('com-registro', 100);

            throw new RuntimeException('o registro da operação falhou');
        }));
    }

    public function test_a_repeated_key_inside_a_larger_operation_keeps_the_operation_alive(): void
    {
        $this->transfer('transferencia-1', 100);

        DB::transaction(function (): void {
            $this->assertFalse($this->transfer('transferencia-1', 100)->wasRecentlyCreated);
            $this->transfer('transferencia-2', 200);
        });

        $this->assertSame(9700, $this->balance($this->ana));
    }

    /**
     * @param  class-string<\Throwable>  $exceptionClass
     */
    private function assertRefused(string $exceptionClass, callable $operation, string $message = ''): void
    {
        $before = [LedgerTransaction::query()->count(), LedgerEntry::query()->count(), LedgerAccount::query()->sum('balance_cents'), $this->balance($this->ana)];

        try {
            $operation();
            $this->fail('A operação deveria ter sido recusada.');
        } catch (\Throwable $exception) {
            $this->assertInstanceOf($exceptionClass, $exception);
            $this->assertStringContainsString($message, $exception->getMessage());
        }

        $this->assertEquals($before, [LedgerTransaction::query()->count(), LedgerEntry::query()->count(), LedgerAccount::query()->sum('balance_cents'), $this->balance($this->ana)]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function deposit(string $key, string $accountCode, int $cents, array $metadata = []): LedgerTransaction
    {
        return $this->ledger->post($key, 'deposit', (new Posting)
            ->debit('settlement', $cents, 'Depósito')
            ->credit($accountCode, $cents, 'Depósito'), $metadata);
    }

    private function transfer(string $key, int $cents): LedgerTransaction
    {
        return $this->ledger->post($key, 'transfer_out', (new Posting)
            ->debit($this->ana, $cents, 'Transferência enviada')
            ->credit($this->bruno, $cents, 'Transferência recebida'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Wallet;

use App\Domain\Money;
use App\Exceptions\Ledger\AccountNotOpenException;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\HoldException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Exceptions\Wallet\WalletException;
use App\Exceptions\Wallet\WithdrawalException;
use App\Models\BankAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletHold;
use App\Models\WithdrawalMethod;
use App\Models\WithdrawalRequest;
use App\Services\Bank\RecentConfirmation;
use App\Services\Wallet\WalletService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithHolders;
use Tests\TestCase;
use Throwable;

final class WalletServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    private WalletService $walletService;

    private User $marina;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->walletService = app(WalletService::class);
        $this->marina = $this->holderWithAccount('Marina Costa', 50000);
        $this->bruno = $this->holderWithAccount('Bruno Dias');
    }

    protected function assertPostConditions(): void
    {
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_deposit_credits_once_per_key(): void
    {
        $first = $this->walletService->deposit($this->walletOf($this->bruno), 1500, 'k1');
        $again = $this->walletService->deposit($this->walletOf($this->bruno), 1500, 'k1');

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1500, $this->cents($this->bruno));
    }

    public function test_the_same_key_serves_two_accounts(): void
    {
        $this->walletService->deposit($this->walletOf($this->bruno), 100, 'k1');
        $this->walletService->deposit($this->walletOf($this->marina), 100, 'k1');

        $this->assertSame(100, $this->cents($this->bruno));
        $this->assertSame(50100, $this->cents($this->marina));
    }

    public function test_transfer_moves_both_sides_in_one_transaction(): void
    {
        $transaction = $this->transfer(12345, 'k1');

        $this->assertSame(37655, $this->cents($this->marina));
        $this->assertSame(12345, $this->cents($this->bruno));
        $this->assertSame(
            ['Transferência para Bruno Dias', 'Transferência de Marina Costa'],
            $transaction->entries()->orderBy('amount_cents')->pluck('memo')->all(),
        );
    }

    public function test_a_repeated_transfer_moves_money_once(): void
    {
        $this->assertSame($this->transfer(12345, 'k1')->id, $this->transfer(12345, 'k1')->id);
        $this->assertRefused(IdempotencyConflictException::class, fn (): LedgerTransaction => $this->transfer(999, 'k1'));

        $this->assertSame(37655, $this->cents($this->marina));
    }

    public function test_transfer_refuses_what_is_wrong(): void
    {
        $marina = $this->walletOf($this->marina);

        $this->assertRefused(InsufficientBalanceException::class, fn (): LedgerTransaction => $this->transfer(50001, 'k1'));
        $this->assertRefused(InvalidArgumentException::class, fn (): LedgerTransaction => $this->transfer(0, 'k2'));
        $this->assertRefused(InvalidArgumentException::class, fn (): LedgerTransaction => $this->transfer(-100, 'k3'));
        $this->assertRefused(WalletException::class, fn (): LedgerTransaction => $this->walletService->transfer($marina, $marina, 100, 'k4', $this->confirmation()));
        $this->assertRefused(AccountNotOpenException::class, fn (): LedgerTransaction => $this->walletService->transfer($marina, $this->unopenedWallet(), 100, 'k5', $this->confirmation()));

        $this->assertSame(50000, $this->cents($this->marina));
    }

    public function test_withdrawal_holds_the_money_and_the_settlement_takes_it_out(): void
    {
        $withdrawal = $this->withdraw(20000, 'k1');

        $this->assertSame('pending', $withdrawal->status);
        $this->assertSame(20000, $withdrawal->amount_cents);
        $this->assertDatabaseHas('withdrawal_requests', ['id' => $withdrawal->id, 'amount' => '200.00']);
        $this->assertSame([30000, 20000], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);

        $this->walletService->processWithdrawal($withdrawal);
        $this->walletService->processWithdrawal($withdrawal);

        $this->assertSame('completed', $withdrawal->refresh()->status);
        $this->assertNotNull($withdrawal->processed_at);
        $this->assertSame([30000, 0], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
    }

    public function test_a_repeated_request_returns_the_same_withdrawal(): void
    {
        $this->assertSame($this->withdraw(20000, 'k1')->id, $this->withdraw(20000, 'k1')->id);

        $this->assertDatabaseCount('withdrawal_requests', 1);
        $this->assertSame(20000, $this->cents($this->marina, 'held'));
    }

    /**
     * @param  'cancelWithdrawal'|'rejectWithdrawal'  $method
     */
    #[DataProvider('returns')]
    public function test_cancelling_or_rejecting_gives_the_money_back(string $method, string $status): void
    {
        $withdrawal = $this->withdraw(20000, 'k1');
        $this->withdraw(10000, 'k2');

        $this->walletService->{$method}($withdrawal, 'Motivo de teste');
        $this->walletService->{$method}($withdrawal, 'Outro motivo');

        $this->assertSame($status, $withdrawal->refresh()->status);
        $this->assertSame('Motivo de teste', $withdrawal->failure_reason);
        $this->assertSame([40000, 10000], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function returns(): array
    {
        return ['cancelado' => ['cancelWithdrawal', 'cancelled'], 'recusado' => ['rejectWithdrawal', 'failed']];
    }

    public function test_a_finished_withdrawal_accepts_no_other_ending(): void
    {
        $settled = $this->withdraw(10000, 'k1');
        $cancelled = $this->withdraw(10000, 'k2');
        $this->withdraw(20000, 'k3');
        $this->walletService->processWithdrawal($settled);
        $this->walletService->cancelWithdrawal($cancelled, 'Desisti');

        $this->assertRefused(WithdrawalException::class, fn () => $this->walletService->cancelWithdrawal($settled, 'Tarde demais'));
        $this->assertRefused(WithdrawalException::class, fn (): LedgerTransaction => $this->walletService->processWithdrawal($cancelled));

        $this->assertSame([20000, 20000], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
        $this->assertSame(['completed', 'cancelled'], [$settled->refresh()->status, $cancelled->refresh()->status]);
    }

    public function test_a_return_that_does_not_fit_keeps_the_money_held_and_can_be_repeated_later(): void
    {
        $wallet = $this->walletOf($this->marina);
        $withdrawal = $this->withdraw(10000, 'k1');
        $this->walletService->deposit($wallet, Money::MAX_CENTS - 40000, 'cheia');

        $this->assertRefused(WalletException::class, fn () => $this->walletService->cancelWithdrawal($withdrawal, 'Desisti'));
        $this->assertSame([Money::MAX_CENTS, 10000, 'pending'], [$this->cents($this->marina), $this->cents($this->marina, 'held'), $withdrawal->refresh()->status]);

        $this->transfer(10000, 'k2');
        $this->walletService->cancelWithdrawal($withdrawal, 'Desisti');
        $this->assertSame([Money::MAX_CENTS, 0, 'cancelled'], [$this->cents($this->marina), $this->cents($this->marina, 'held'), $withdrawal->refresh()->status]);
    }

    public function test_withdrawal_refuses_more_than_the_available_balance(): void
    {
        $this->withdraw(40000, 'k1');

        $this->assertRefused(InsufficientBalanceException::class, fn (): WithdrawalRequest => $this->withdraw(10001, 'k2'));

        $this->assertDatabaseCount('withdrawal_requests', 1);
        $this->assertSame(10000, $this->cents($this->marina));
    }

    public function test_withdrawal_goes_only_to_a_bank_account_of_the_holder(): void
    {
        $this->assertRefused(WalletException::class, fn (): WithdrawalRequest => $this->walletService->requestWithdrawal(
            $this->walletOf($this->marina), 100, WithdrawalMethod::pix()->id, $this->bankAccount($this->bruno), 'k1', $this->confirmation(),
        ));

        $this->assertSame(50000, $this->cents($this->marina));
    }

    public function test_a_withdrawal_from_before_the_ledger_moves_nothing(): void
    {
        $old = WithdrawalRequest::query()->create([
            'wallet_id' => $this->walletOf($this->marina)->id,
            'amount' => '100.00',
            'method' => 'pix',
            'status' => 'pending',
            'bank_account' => [],
        ]);

        $this->assertRefused(WithdrawalException::class, fn (): LedgerTransaction => $this->walletService->processWithdrawal($old));
        $this->assertRefused(WithdrawalException::class, fn () => $this->walletService->cancelWithdrawal($old, 'Antigo'));

        $this->assertSame(0, $this->cents($this->marina, 'held'));
    }

    public function test_a_hold_leaves_the_available_balance_and_returns_once(): void
    {
        $wallet = $this->walletOf($this->marina);
        $hold = $this->walletService->createHold($wallet, 30000, 'Garantia', 'k1');

        $this->assertSame($hold->id, $this->walletService->createHold($wallet, 30000, 'Garantia', 'k1')->id);
        $this->assertRefused(InsufficientBalanceException::class, fn (): WalletHold => $this->walletService->createHold($wallet, 20001, 'Garantia', 'k2'));
        $this->assertSame([20000, 30000], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);

        $this->walletService->releaseHold($hold);
        $this->walletService->releaseHold($hold);

        $this->assertSame('released', $hold->refresh()->status);
        $this->assertSame([50000, 0], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
    }

    public function test_only_overdue_holds_expire(): void
    {
        $wallet = $this->walletOf($this->marina);
        $overdue = $this->walletService->createHold($wallet, 10000, 'Vence logo', 'k1', now()->addHour());
        $later = $this->walletService->createHold($wallet, 5000, 'Vence depois', 'k2', now()->addDays(2));
        $this->walletService->createHold($wallet, 1000, 'Sem prazo', 'k3');

        $this->travel(2)->hours();

        $this->assertSame(1, $this->walletService->expireHolds());
        $this->assertSame(0, $this->walletService->expireHolds());
        $this->assertSame(['expired', 'active'], [$overdue->refresh()->status, $later->refresh()->status]);
        $this->assertSame([44000, 6000], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
    }

    public function test_a_hold_from_before_the_ledger_moves_nothing(): void
    {
        $old = WalletHold::query()->create(['wallet_id' => $this->walletOf($this->marina)->id, 'amount' => '10.00', 'reason' => 'Antigo', 'status' => 'active']);

        $this->assertRefused(HoldException::class, fn () => $this->walletService->releaseHold($old));
    }

    public function test_pending_balance_is_not_available_until_released(): void
    {
        $wallet = $this->walletOf($this->bruno);
        $this->walletService->addPendingBalance($wallet, 5000, 'k1');

        $this->assertSame([0, 5000], [$this->walletService->getAvailableBalance($wallet), $this->walletService->getPendingBalance($wallet)]);
        $this->assertRefused(InsufficientBalanceException::class, fn (): LedgerTransaction => $this->walletService->releasePendingBalance($wallet, 5001, 'k2'));

        $this->walletService->releasePendingBalance($wallet, 3000, 'k3');

        $this->assertSame([3000, 2000], [$this->walletService->getAvailableBalance($wallet), $this->walletService->getPendingBalance($wallet)]);
        $this->assertSame(5000, $this->walletService->getTotalBalance($wallet));
    }

    public function test_refund_undoes_once_and_points_to_the_original(): void
    {
        $transfer = $this->transfer(10000, 'k1');

        $refund = $this->walletService->refund($transfer, 'Enviado por engano');
        $this->assertSame($refund->id, $this->walletService->refund($transfer, 'Enviado por engano')->id);

        $this->assertSame($transfer->id, $refund->reverses_id);
        $this->assertSame([50000, 0], [$this->cents($this->marina), $this->cents($this->bruno)]);
    }

    public function test_refund_never_leaves_an_account_negative_nor_undoes_a_withdrawal(): void
    {
        $transfer = $this->transfer(10000, 'k1');
        $this->walletService->transfer($this->walletOf($this->bruno), $this->walletOf($this->marina), 1, 'k2', $this->confirmation());
        $withdrawal = $this->withdraw(100, 'k3');

        $this->assertRefused(InsufficientBalanceException::class, fn (): LedgerTransaction => $this->walletService->refund($transfer, 'Engano'));
        $this->assertRefused(WalletException::class, fn (): LedgerTransaction => $this->walletService->refund(
            LedgerTransaction::query()->findOrFail($withdrawal->ledger_transaction_id), 'Engano',
        ));

        $this->assertSame(9999, $this->cents($this->bruno));
    }

    public function test_history_shows_only_the_account_itself_newest_first(): void
    {
        $this->transfer(10000, 'k1');
        $this->travel(3)->days();
        $this->walletService->deposit($this->walletOf($this->marina), 700, 'k2');

        $marina = $this->walletOf($this->marina);
        $entries = $this->walletService->getTransactionHistory($marina);

        $this->assertSame([700, -10000, 50000], $this->amounts($entries->items()));
        $this->assertSame([40700, 40000, 50000], array_map(fn (LedgerEntry $entry): int => $entry->balance_after_cents, $entries->items()));
        $this->assertSame([10000], $this->amounts($this->walletService->getTransactionHistory($this->walletOf($this->bruno))->items()));
        $this->assertSame([-10000], $this->amounts($this->walletService->getTransactionHistory($marina, ['direction' => 'debit'])->items()));
        $this->assertSame([700, 50000], $this->amounts($this->walletService->getTransactionHistory($marina, ['direction' => 'credit'])->items()));
        $this->assertSame([-10000], $this->amounts($this->walletService->getTransactionHistory($marina, ['type_code' => 'transfer'])->items()));
        $this->assertSame([700], $this->amounts($this->walletService->getTransactionHistory($marina, ['start_date' => now()->toDateString()])->items()));
        $this->assertSame([-10000, 50000], $this->amounts($this->walletService->getTransactionHistory($marina, ['end_date' => now()->subDay()->toDateString()])->items()));
    }

    /**
     * @param  array<int, LedgerEntry>  $entries
     * @return list<int>
     */
    private function amounts(array $entries): array
    {
        return array_values(array_map(fn (LedgerEntry $entry): int => $entry->amount_cents, $entries));
    }

    private function transfer(int $cents, string $key): LedgerTransaction
    {
        return $this->walletService->transfer($this->walletOf($this->marina), $this->walletOf($this->bruno), $cents, $key, $this->confirmation());
    }

    private function withdraw(int $cents, string $key): WithdrawalRequest
    {
        return $this->walletService->requestWithdrawal(
            $this->walletOf($this->marina), $cents, WithdrawalMethod::pix()->id, $this->bankAccount($this->marina), $key, $this->confirmation(),
        );
    }

    private function unopenedWallet(): Wallet
    {
        return Wallet::query()->create(['business_id' => $this->holder('Sem Conta')->business_id]);
    }

    private function confirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new WalletException('A confirmação de agora não valeu.');
    }

    private function bankAccount(User $user): BankAccount
    {
        return BankAccount::query()->firstOrCreate(['business_id' => $user->business_id, 'is_active' => true], [
            'bank_code' => '001',
            'bank_name' => 'Banco do Brasil',
            'agency' => '1234',
            'account' => '56789-0',
            'holder_name' => $user->name,
            'holder_document' => '52998224725',
        ]);
    }

    /**
     * @param  class-string<Throwable>  $exception
     */
    private function assertRefused(string $exception, Closure $operation): void
    {
        try {
            $operation();
        } catch (Throwable $thrown) {
            $this->assertInstanceOf($exception, $thrown);

            return;
        }

        $this->fail("A operação passou e devia lançar {$exception}.");
    }
}

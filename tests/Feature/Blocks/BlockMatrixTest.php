<?php

declare(strict_types=1);

namespace Tests\Feature\Blocks;

use App\Domain\Blocks\BlockType;
use App\Domain\Cards\DeclineReason;
use App\Domain\Loans\AmortizationSystem;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Domain\Pix\PixParty;
use App\Exceptions\Blocks\AccountBlockedException;
use App\Models\BankAccount;
use App\Models\ConsortiumQuota;
use App\Models\PixPayment;
use App\Models\User;
use App\Models\WithdrawalMethod;
use App\Models\WithdrawalRequest;
use App\Services\Bank\BusinessDate;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Consortium\BidService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Debts\AgreementService;
use App\Services\Loans\LoanService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
use App\Services\Wallet\WalletService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithOperators;
use Tests\Feature\Cards\WithCards;
use Tests\Feature\Debts\WithAgreements;
use Tests\TestCase;

/**
 * A tabela da seção 4.1 do plano da v2, uma célula por teste.
 */
final class BlockMatrixTest extends TestCase
{
    use RefreshDatabase;
    use WithAgreements;
    use WithBankInvariants;
    use WithCards;
    use WithOperators;

    private const string INCOMING = 'entra';

    private const string OUTGOING = 'sai';

    private const string DEBT = 'dívida';

    private const string ALWAYS = 'sempre';

    private const array OPERATIONS = [
        'receber depósito' => self::INCOMING,
        'receber transferência' => self::INCOMING,
        'receber Pix' => self::INCOMING,
        'transferir' => self::OUTGOING,
        'enviar Pix' => self::OUTGOING,
        'sacar' => self::OUTGOING,
        'dar lance' => self::OUTGOING,
        'contratar empréstimo' => self::OUTGOING,
        'pagar parcela de empréstimo' => self::DEBT,
        'aceitar acordo com entrada' => self::DEBT,
        'pagar parcela de acordo' => self::DEBT,
        'pagar parcela de consórcio' => self::DEBT,
        'devolver Pix' => self::ALWAYS,
        'banco liquida saque já pedido' => self::ALWAYS,
        'cancelar saque já pedido' => self::ALWAYS,
        'cancelar lance já dado' => self::ALWAYS,
        'pagar fatura do cartão' => self::DEBT,
        'loja confirma compra já autorizada' => self::ALWAYS,
        'loja estorna compra' => self::INCOMING,
        'receber crédito do cartão' => self::INCOMING,
    ];

    private const array AUTOMATIC_DEBITS = ['parcela de empréstimo', 'parcela de acordo', 'parcela de consórcio'];

    private const array BLOCKS = [
        'sem bloqueio' => [self::INCOMING, self::OUTGOING, self::DEBT, self::ALWAYS],
        'só saída' => [self::INCOMING, self::DEBT, self::ALWAYS],
        'total' => [self::INCOMING, self::ALWAYS],
        'valor completo' => [self::INCOMING, self::OUTGOING, self::DEBT, self::ALWAYS],
        'valor com parte faltando' => [self::INCOMING, self::ALWAYS],
    ];

    private User $marina;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        config(['banking.simulator' => true]);
        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount('Marina Costa', 500000);
        $this->bruno = $this->holderWithAccount('Bruno Dias', 500000);
    }

    #[DataProvider('cells')]
    public function test_the_operation_follows_the_matrix(string $operation, string $block): void
    {
        $run = $this->prepare($operation);
        $this->blockMarina($block);
        $before = $this->ledgerCount();

        if (in_array(self::OPERATIONS[$operation], self::BLOCKS[$block], true)) {
            $run();
            $this->assertGreaterThan($before, $this->ledgerCount());
            $this->assertBankInvariants();

            return;
        }

        $this->assertRefused($run);
        $this->assertSame($before, $this->ledgerCount());
    }

    #[DataProvider('automaticDebits')]
    public function test_the_automatic_debit_follows_the_matrix(string $debt, string $block): void
    {
        $isPaid = $this->debtDueTomorrow($debt);
        $this->blockMarina($block);

        $this->advance(1);

        $this->assertSame(in_array(self::DEBT, self::BLOCKS[$block], true), $isPaid());
        $this->assertBankInvariants();
    }

    #[DataProvider('blocks')]
    public function test_the_person_still_sees_balance_and_statement(string $block): void
    {
        $this->blockMarina($block);

        foreach (['account.index', 'statement.index'] as $route) {
            $this->actingAs($this->marina->refresh())->get(route($route))->assertOk();
        }
    }

    /**
     * A compra não passa pelo livro-caixa: a recusa é uma compra gravada como recusada.
     */
    #[DataProvider('blocks')]
    public function test_a_card_purchase_follows_the_row_of_what_goes_out(string $block): void
    {
        $card = $this->cardOf($this->marina);
        $this->blockMarina($block);

        $purchase = $this->authorizePurchase($card, 1000);

        $this->assertSame(in_array(self::OUTGOING, self::BLOCKS[$block], true) ? null : DeclineReason::AccountBlocked, $purchase->decline_reason);
        $this->assertBankInvariants();
    }

    /**
     * Quem já transferiu e perdeu a resposta no caminho recebe o que foi feito, e não a notícia de um bloqueio posterior.
     */
    public function test_repeating_what_was_done_before_the_block_returns_the_original(): void
    {
        $transfer = fn () => app(WalletService::class)->transfer($this->walletOf($this->marina), $this->walletOf($this->bruno), 1000, 'antes', $this->confirmation());
        $original = $transfer();
        $this->blockMarina('total');

        $this->assertSame($original->id, $transfer()->id);
    }

    public function test_two_blocks_the_strongest_wins_and_releasing_one_keeps_the_other(): void
    {
        $pay = $this->prepare('pagar parcela de empréstimo');
        $this->block($this->marina, BlockType::Outbound);
        $total = $this->block($this->marina, BlockType::Total);
        $this->assertRefused($pay);

        $this->releaseBlock($total);

        $pay();
        $this->assertRefused(fn () => app(WalletService::class)->transfer($this->walletOf($this->marina), $this->walletOf($this->bruno), 1, 'depois', $this->confirmation()));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function cells(): array
    {
        return self::cross(array_keys(self::OPERATIONS));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function automaticDebits(): array
    {
        return self::cross(self::AUTOMATIC_DEBITS);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function blocks(): array
    {
        return array_combine(array_keys(self::BLOCKS), array_map(fn (string $block): array => [$block], array_keys(self::BLOCKS)));
    }

    /**
     * @param  list<string>  $rows
     * @return array<string, array{string, string}>
     */
    private static function cross(array $rows): array
    {
        $cells = [];

        foreach ($rows as $row) {
            foreach (array_keys(self::BLOCKS) as $block) {
                $cells["{$row}, {$block}"] = [$row, $block];
            }
        }

        return $cells;
    }

    private function blockMarina(string $block): void
    {
        $balance = $this->cents($this->marina);

        match ($block) {
            'sem bloqueio' => null,
            'só saída' => $this->block($this->marina, BlockType::Outbound),
            'total' => $this->block($this->marina, BlockType::Total),
            'valor completo' => $this->block($this->marina, BlockType::Amount, 100),
            // Só uma parte do que falta entra antes da operação: sobra saldo livre, e mesmo assim nada sai.
            'valor com parte faltando' => $this->block($this->marina, BlockType::Amount, $balance + 1_000_000) && $this->deposit($this->marina, 300000),
            default => $this->fail("Bloqueio sem cenário: {$block}."),
        };
    }

    private function assertRefused(Closure $run): void
    {
        try {
            $run();
        } catch (AccountBlockedException $exception) {
            $this->assertStringNotContainsString(config('blocks.reasons.security_check'), $exception->getMessage());

            return;
        }

        $this->fail('A operação passou pelo bloqueio.');
    }

    private function prepare(string $operation): Closure
    {
        $wallet = $this->walletOf($this->marina);
        $other = $this->walletOf($this->bruno);
        $wallets = app(WalletService::class);
        $confirmation = $this->confirmation();

        return match ($operation) {
            'receber depósito' => fn () => $this->deposit($this->marina, 1000),
            'receber transferência' => fn () => $wallets->transfer($other, $wallet, 1000, 'recebe', $confirmation),
            'receber Pix' => fn () => app(PixPaymentService::class)->receive($wallet, new PixParty('Rafael Vizinho', '529.982.247-25', 'Banco Vizinho', '99999999'), 1000, 'recebe'),
            'transferir' => fn () => $wallets->transfer($wallet, $other, 1000, 'envia', $confirmation),
            'enviar Pix' => $this->pixFrom($this->marina, $this->bruno),
            'sacar' => $this->withdrawal(),
            'dar lance' => $this->bid(...),
            'contratar empréstimo' => fn () => app(LoanService::class)->contract($wallet, AmortizationSystem::Price, 100000, 12, 'contrata', $confirmation),
            'pagar parcela de empréstimo' => $this->loanInstallment(),
            'aceitar acordo com entrada' => $this->agreement(),
            'pagar parcela de acordo' => $this->agreementPayment(),
            'pagar parcela de consórcio' => $this->consortiumInstallment(),
            'devolver Pix' => $this->refund(),
            'banco liquida saque já pedido' => $this->finishing(fn (WithdrawalRequest $request) => $wallets->processWithdrawal($request)),
            'cancelar saque já pedido' => $this->finishing(fn (WithdrawalRequest $request) => $wallets->cancelWithdrawal($request, 'mudei de ideia')),
            'cancelar lance já dado' => $this->cancelledBid(),
            'pagar fatura do cartão' => $this->cardInvoicePayment(),
            'loja confirma compra já autorizada' => $this->cardCapture(),
            'loja estorna compra' => $this->cardRefund(),
            'receber crédito do cartão' => $this->cardCredit(),
            default => $this->fail("Operação sem cenário: {$operation}."),
        };
    }

    /**
     * @return Closure(): PixPayment
     */
    private function pixFrom(User $payer, User $receiver): Closure
    {
        $key = PixKey::fromStored(app(PixKeyService::class)->register($this->walletOf($receiver), PixKeyType::Email)->key);
        $registration = app(PixDirectoryService::class)->find($key)?->registrationId;

        return fn (): PixPayment => app(PixPaymentService::class)->send($this->walletOf($payer), $key, $registration, 1000, PixOrigin::Key, 'pix', $this->confirmation());
    }

    private function refund(): Closure
    {
        $payment = $this->pixFrom($this->bruno, $this->marina)();

        return fn () => app(PixRefundService::class)->refund($this->walletOf($this->marina), $payment, 1000, 'devolve', $this->confirmation());
    }

    /**
     * @return Closure(): WithdrawalRequest
     */
    private function withdrawal(): Closure
    {
        $account = BankAccount::query()->create([
            'business_id' => $this->marina->business_id,
            'bank_code' => '001',
            'bank_name' => 'Banco do Brasil',
            'agency' => '1234',
            'account' => '56789-0',
            'holder_name' => 'Marina Costa',
            'holder_document' => '52998224725',
            'is_active' => true,
        ]);
        $method = (int) WithdrawalMethod::query()->where('code', 'pix')->value('id');

        return fn (): WithdrawalRequest => app(WalletService::class)->requestWithdrawal($this->walletOf($this->marina), 5000, $method, $account, 'saque', $this->confirmation());
    }

    private function finishing(Closure $finish): Closure
    {
        $request = $this->withdrawal()();

        return fn () => $finish($request);
    }

    private function quota(): ConsortiumQuota
    {
        $consortium = app(ConsortiumService::class);
        $group = $consortium->openGroup('Grupo de teste', 120000, 6, 6, app(BusinessDate::class)->today()->addDays(10));

        return $consortium->join($this->walletOf($this->marina), $group, 6);
    }

    private function bid(): void
    {
        app(BidService::class)->place($this->quota(), 1, 'lance');
    }

    private function cancelledBid(): Closure
    {
        $bid = app(BidService::class)->place($this->quota(), 1, 'lance');

        return fn () => app(BidService::class)->cancel($bid);
    }

    private function consortiumInstallment(): Closure
    {
        $quota = $this->quota();

        return fn () => app(ConsortiumService::class)->pay($quota->installments()->where('number', 1)->sole());
    }

    private function loanInstallment(): Closure
    {
        $loan = $this->borrow($this->marina);
        $installment = $this->installment($loan, 1);
        $installment->update(['due_date' => app(BusinessDate::class)->today()]);

        return fn () => app(LoanService::class)->pay($installment);
    }

    private function agreement(): Closure
    {
        $proposal = $this->proposeInInstallments($this->loanOfTheExample($this->marina));
        $this->deposit($this->marina, 500000);

        return fn () => $this->accept($proposal);
    }

    private function agreementPayment(): Closure
    {
        $proposal = $this->agreement();
        $installment = $this->agreementInstallment($proposal(), 1);
        $installment->update(['due_date' => app(BusinessDate::class)->today()]);

        return fn () => app(AgreementService::class)->pay($installment);
    }

    /**
     * @return Closure(): bool
     */
    private function debtDueTomorrow(string $debt): Closure
    {
        $tomorrow = app(BusinessDate::class)->today()->addDay();
        $installment = match ($debt) {
            'parcela de empréstimo' => $this->installment($this->borrow($this->marina), 1),
            'parcela de acordo' => $this->agreementInstallment($this->agreement()(), 1),
            'parcela de consórcio' => $this->quota()->installments()->where('number', 1)->sole(),
            default => $this->fail("Dívida sem cenário: {$debt}."),
        };
        $installment->update(['due_date' => $tomorrow]);

        return fn (): bool => ! is_null($installment->refresh()->ledger_transaction_id);
    }

    private function cardInvoicePayment(): Closure
    {
        $card = $this->cardOf($this->marina);
        $this->buy($card, 1000);
        $this->advance(6);

        return fn () => app(CardInvoiceService::class)->pay($this->invoice($card, 1), $this->confirmation());
    }

    private function cardCapture(): Closure
    {
        $purchase = $this->authorizePurchase($this->cardOf($this->marina), 1000);

        return fn () => app(CardPurchaseService::class)->capture($purchase);
    }

    private function cardRefund(): Closure
    {
        $purchase = $this->buy($this->cardOf($this->marina), 1000);

        return fn () => $this->refundPurchase($purchase, 1000, 'estorna');
    }

    private function cardCredit(): Closure
    {
        $this->cardInvoicePayment()();
        $card = $this->cardOf($this->marina);
        $this->refundPurchase($card->purchases()->sole(), 1000);

        return fn () => app(CardInvoiceService::class)->receiveCredit($card, 'recebe');
    }

    private function ledgerCount(): int
    {
        return DB::table('ledger_transactions')->count();
    }
}

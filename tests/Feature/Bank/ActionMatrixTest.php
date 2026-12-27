<?php

declare(strict_types=1);

namespace Tests\Feature\Bank;

use App\Domain\Access\UserRole;
use App\Domain\Blocks\BlockType;
use App\Domain\Cards\DisputeReason;
use App\Domain\Loans\AmortizationSystem;
use App\Domain\Pix\MedSituation;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Exceptions\Fraud\OperationHeldException;
use App\Livewire\Account;
use App\Livewire\Cards;
use App\Livewire\Consortium;
use App\Livewire\Debts;
use App\Livewire\Loans;
use App\Livewire\Operator;
use App\Livewire\Pix;
use App\Livewire\Simulator;
use App\Livewire\Statement;
use App\Livewire\Transfer;
use App\Livewire\Withdrawals;
use App\Models\BankAccount;
use App\Models\ConsortiumGroup;
use App\Models\DebtAgreement;
use App\Models\FraudReview;
use App\Models\LoanInstallment;
use App\Models\PixKeyRegistration;
use App\Models\PixPayment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalMethod;
use App\Services\Bank\BusinessDate;
use App\Services\Cards\CardDisputeService;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixMedService;
use App\Services\Pix\PixPaymentService;
use App\Services\Wallet\WalletService;
use Closure;
use FilesystemIterator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use Tests\Concerns\WithDatabaseSnapshot;
use Tests\Concerns\WithOperators;
use Tests\Feature\Cards\WithCards;
use Tests\Feature\Debts\WithAgreements;
use Tests\TestCase;

/**
 * Toda ação pública de componente do banco, chamada como o navegador chama. Cada uma tem a prova de que, com tudo em
 * ordem, ela faz o que diz: sem isso, uma recusa por outro motivo passaria por proteção.
 */
final class ActionMatrixTest extends TestCase
{
    use RefreshDatabase;
    use WithAgreements;
    use WithCards;
    use WithDatabaseSnapshot;
    use WithOperators;

    /** Saída de dinheiro, ou o botão dela: exige confirmação recente. */
    private const string CONFIRMED = 'confirmada';

    /** Papel do mundo de fora: não existe com o simulador desligado. */
    private const string SIMULATOR = 'simulador';

    /** Muda dinheiro sem sair da conta de quem pede, ou paga o que ela já deve. */
    private const string MONEY = 'dinheiro';

    /** Grava algo que não é lançamento. */
    private const string CHANGE = 'grava';

    /** Decisão de quem trabalha no banco: exige o papel e confirmação recente. */
    private const string OPERATOR = 'operador';

    private const string READ = 'leitura';

    // Telas da loja, do acesso e das configurações, que não são do banco. Componente novo fora daqui entra na matriz.
    private const array NOT_BANK = ['Actions', 'Auth', 'Coupons', 'Customers', 'Dashboard', 'GlobalModal', 'Integrations', 'Invoices', 'Links', 'Products', 'Settings', 'Webhooks'];

    // Compra não confirmada só reserva limite, e bloqueio não é dinheiro: gravam, e o livro-caixa não anda.
    private const array CARD_WITHOUT_LEDGER = ['cartão: desbloquear', 'cartão: comprar', 'cartão: loja cancela'];

    private const string LIFECYCLE = '/^(mount|boot|render|hydrate|dehydrate|updating|updated|exception)/';

    private User $marina;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        config(['banking.simulator' => true]);
        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount('Marina Costa', 500000);
        $this->bruno = $this->holderWithAccount('Bruno Dias', 500000);
        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_every_public_action_of_the_bank_is_in_the_matrix(): void
    {
        $public = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Livewire'), FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative = substr($file->getPathname(), strlen(app_path('Livewire')) + 1, -4);
            $class = 'App\\Livewire\\'.str_replace('/', '\\', $relative);

            if (in_array(explode('/', $relative)[0], self::NOT_BANK, true) || ! class_exists($class) || ! is_subclass_of($class, Component::class)) {
                continue;
            }

            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                // Método de trait do pacote, como a paginação, não é nosso. Propriedade computada o Livewire não deixa chamar.
                if (str_starts_with((string) $method->getFileName(), app_path()) && ! $method->isStatic() && $method->getAttributes(Computed::class) === [] && preg_match(self::LIFECYCLE, $method->getName()) !== 1) {
                    $public[] = "{$class}::{$method->getName()}";
                }
            }
        }

        $listed = array_map(fn (array $entry): string => "{$entry[0]}::{$entry[1]}", array_values(self::actions()));
        sort($public);
        sort($listed);

        $this->assertSame($listed, $public, 'Ação pública fora da matriz, ou na matriz sem existir.');
    }

    #[DataProvider('everyAction')]
    public function test_with_everything_in_order_the_action_does_its_job(string $name): void
    {
        [, , $kind] = self::actions()[$name];
        [$screen, $arguments] = $this->prepare($name);
        $ledger = $this->ledger();
        $everything = $this->snapshot();

        $screen->call(self::actions()[$name][1], ...$arguments)->assertHasNoErrors()->assertStatus(200);

        match (true) {
            $name === 'saque: abrir formulário' => $screen->assertDispatched('openModal'),
            in_array($kind, [self::MONEY, self::CONFIRMED, self::SIMULATOR], true) && ! in_array($name, ['limite Pix', 'avançar dias', ...self::CARD_WITHOUT_LEDGER], true) => $this->assertNotSame($ledger, $this->ledger(), "{$name} deveria lançar"),
            $kind === self::READ => $this->assertSame($ledger, $this->ledger()),
            default => $this->assertNotSame($everything, $this->snapshot(), "{$name} deveria gravar"),
        };
    }

    #[DataProvider('everyAction')]
    public function test_without_an_open_account_the_action_posts_nothing(string $name): void
    {
        [, $method] = self::actions()[$name];
        [$screen, $arguments] = $this->prepare($name);
        Wallet::query()->update(['opened_at' => null]);
        $this->actingAs($this->marina->fresh() ?? $this->fail('Marina sumiu.'));
        $ledger = $this->ledger();

        $screen->call($method, ...$arguments);

        $this->assertSame($ledger, $this->ledger());
    }

    #[DataProvider('confirmedActions')]
    public function test_with_the_confirmation_expired_nothing_moves_and_it_asks_again(string $name): void
    {
        [, $method] = self::actions()[$name];
        [$screen, $arguments] = $this->prepare($name);
        $this->travel(16)->minutes();
        $everything = $this->snapshot();

        $screen->call($method, ...$arguments)->assertRedirect(route('password.confirm'))->assertNotDispatched('openModal');

        $this->assertSame($everything, $this->snapshot());
    }

    #[DataProvider('simulatorActions')]
    public function test_with_the_simulator_off_the_action_does_not_exist(string $name): void
    {
        [, $method] = self::actions()[$name];
        [$screen, $arguments] = $this->prepare($name);
        config(['banking.simulator' => false]);
        $everything = $this->snapshot();

        $screen->call($method, ...$arguments)->assertStatus(404);

        $this->assertSame($everything, $this->snapshot());
    }

    #[DataProvider('operatorActions')]
    public function test_to_a_customer_the_action_of_the_operator_does_not_exist(string $name): void
    {
        [, $method] = self::actions()[$name];
        [$screen, $arguments] = $this->prepare($name);
        $this->actingAs($this->bruno);
        $everything = $this->snapshot();

        $screen->call($method, ...$arguments)->assertStatus(404);

        $this->assertSame($everything, $this->snapshot());
    }

    #[DataProvider('operatorActions')]
    public function test_who_lost_the_role_with_the_screen_open_is_refused_on_the_next_click(string $name): void
    {
        [, $method] = self::actions()[$name];
        [$screen, $arguments] = $this->prepare($name);
        User::query()->where('role', UserRole::Operator)->update(['role' => UserRole::Customer]);
        $everything = $this->snapshot();

        $screen->call($method, ...$arguments)->assertStatus(404);

        $this->assertSame($everything, $this->snapshot());
    }

    /**
     * @return array<string, array{class-string<Component>, string, string}>
     */
    private static function actions(): array
    {
        return [
            'abrir conta' => [Account\Open::class, 'open', self::CHANGE],
            'saldo: atualizar' => [Account\Index::class, 'refreshBalance', self::READ],
            'depósito' => [Simulator\Index::class, 'deposit', self::SIMULATOR],
            'avançar dias' => [Simulator\Index::class, 'advanceDays', self::SIMULATOR],
            'transferência: conferir' => [Transfer\Index::class, 'review', self::READ],
            'transferência: voltar' => [Transfer\Index::class, 'back', self::READ],
            'transferência: confirmar' => [Transfer\Index::class, 'confirm', self::CONFIRMED],
            'transferência: outra' => [Transfer\Index::class, 'startOver', self::READ],
            'Pix: procurar' => [Pix\Index::class, 'find', self::READ],
            'Pix: conferir' => [Pix\Index::class, 'review', self::READ],
            'Pix: voltar' => [Pix\Index::class, 'back', self::READ],
            'Pix: enviar' => [Pix\Index::class, 'confirm', self::CONFIRMED],
            'Pix: outro' => [Pix\Index::class, 'startOver', self::READ],
            'chave: cadastrar' => [Pix\Keys::class, 'register', self::CHANGE],
            'chave: remover' => [Pix\Keys::class, 'remove', self::CHANGE],
            'limite Pix' => [Pix\Limits::class, 'save', self::CONFIRMED],
            'código Pix: gerar' => [Pix\Receive::class, 'generate', self::READ],
            'Pix de fora' => [Pix\ReceiveFromOutside::class, 'receive', self::SIMULATOR],
            'devolução' => [Pix\Refund::class, 'refund', self::CONFIRMED],
            'contestação: situação' => [Pix\Contest::class, 'choose', self::READ],
            'contestação: relato' => [Pix\Contest::class, 'review', self::READ],
            'contestação: voltar' => [Pix\Contest::class, 'back', self::READ],
            'contestação: abrir' => [Pix\Contest::class, 'open', self::MONEY],
            'contestação: desistir' => [Pix\Contest::class, 'giveUp', self::MONEY],
            'saque: pedir' => [Withdrawals\Form::class, 'submit', self::CONFIRMED],
            'saque: tudo' => [Withdrawals\Form::class, 'withdrawEverything', self::READ],
            'saque: fechar' => [Withdrawals\Form::class, 'close', self::READ],
            'saque: abrir formulário' => [Withdrawals\Index::class, 'openForm', self::CONFIRMED],
            'saque: abrir conta bancária' => [Withdrawals\Index::class, 'openBankAccountForm', self::READ],
            'saque: atualizar' => [Withdrawals\Index::class, 'refreshData', self::READ],
            'saque: cancelar' => [Withdrawals\Index::class, 'cancel', self::MONEY],
            'saque: liquidar' => [Withdrawals\Index::class, 'settle', self::SIMULATOR],
            'saque: recusar' => [Withdrawals\Index::class, 'reject', self::SIMULATOR],
            'conta bancária: salvar' => [Withdrawals\AccountForm::class, 'submit', self::CHANGE],
            'conta bancária: usar outra' => [Withdrawals\AccountForm::class, 'selectSavedAccount', self::CHANGE],
            'conta bancária: apagar' => [Withdrawals\AccountForm::class, 'deleteSavedAccount', self::CHANGE],
            'conta bancária: escolher banco' => [Withdrawals\AccountForm::class, 'selectBank', self::READ],
            'conta bancária: trocar banco' => [Withdrawals\AccountForm::class, 'clearSelectedBank', self::READ],
            'conta bancária: aba' => [Withdrawals\AccountForm::class, 'setTab', self::READ],
            'conta bancária: fechar' => [Withdrawals\AccountForm::class, 'close', self::READ],
            'extrato: limpar' => [Statement\Index::class, 'clearFilters', self::READ],
            'extrato: imprimir' => [Statement\Index::class, 'printAll', self::READ],
            'extrato: CSV' => [Statement\Index::class, 'export', self::READ],
            'empréstimo: simular' => [Loans\Index::class, 'simulate', self::READ],
            'empréstimo: contratar' => [Loans\Contract::class, 'confirm', self::CONFIRMED],
            'empréstimo: pagar parcela' => [Loans\Show::class, 'pay', self::MONEY],
            'acordo: calcular' => [Debts\Propose::class, 'calculate', self::READ],
            'acordo: propor à vista' => [Debts\Propose::class, 'proposeCash', self::CHANGE],
            'acordo: propor parcelado' => [Debts\Propose::class, 'proposeInstallments', self::CHANGE],
            'acordo: aceitar' => [Debts\Show::class, 'accept', self::MONEY],
            'acordo: pagar parcela' => [Debts\Show::class, 'pay', self::MONEY],
            'consórcio: entrar' => [Consortium\GroupShow::class, 'join', self::CHANGE],
            'consórcio: pagar parcela' => [Consortium\QuotaShow::class, 'pay', self::MONEY],
            'consórcio: lance' => [Consortium\QuotaShow::class, 'bid', self::MONEY],
            'consórcio: cancelar lance' => [Consortium\QuotaShow::class, 'cancelBid', self::MONEY],
            'consórcio: assembleia' => [Consortium\HoldAssembly::class, 'hold', self::SIMULATOR],
            'cartão: pedir' => [Cards\Index::class, 'order', self::CHANGE],
            'cartão: bloquear' => [Cards\Index::class, 'block', self::CHANGE],
            'cartão: desbloquear' => [Cards\Index::class, 'unblock', self::CONFIRMED],
            'cartão: receber crédito' => [Cards\Index::class, 'receiveCredit', self::MONEY],
            'cartão: comprar' => [Cards\Index::class, 'authorizePurchase', self::SIMULATOR],
            'cartão: loja confirma' => [Cards\Index::class, 'capture', self::SIMULATOR],
            'cartão: loja cancela' => [Cards\Index::class, 'cancel', self::SIMULATOR],
            'cartão: loja estorna' => [Cards\Index::class, 'refund', self::SIMULATOR],
            'cartão: cliente cancela' => [Cards\Index::class, 'cancelPurchase', self::CHANGE],
            'fatura: pagar' => [Cards\Invoice::class, 'pay', self::CONFIRMED],
            'compra contestada: motivo' => [Cards\Dispute::class, 'choose', self::READ],
            'compra contestada: relato' => [Cards\Dispute::class, 'review', self::READ],
            'compra contestada: voltar' => [Cards\Dispute::class, 'back', self::READ],
            'compra contestada: abrir' => [Cards\Dispute::class, 'open', self::MONEY],
            'operador: bloquear' => [Operator\Accounts\Show::class, 'block', self::OPERATOR],
            'operador: desbloquear' => [Operator\Accounts\Show::class, 'releaseBlock', self::OPERATOR],
            'operador: ver análise' => [Operator\Reviews\Index::class, 'open', self::READ],
            'operador: aprovar' => [Operator\Reviews\Index::class, 'approve', self::OPERATOR],
            'operador: rejeitar' => [Operator\Reviews\Index::class, 'reject', self::OPERATOR],
            'operador: ver contestação' => [Operator\Contestations\Index::class, 'open', self::READ],
            'operador: aceitar contestação' => [Operator\Contestations\Index::class, 'accept', self::OPERATOR],
            'operador: não aceitar contestação' => [Operator\Contestations\Index::class, 'reject', self::OPERATOR],
            'operador: ver compra contestada' => [Operator\Contestations\Cards::class, 'open', self::READ],
            'operador: a favor do cliente' => [Operator\Contestations\Cards::class, 'accept', self::OPERATOR],
            'operador: contra o cliente' => [Operator\Contestations\Cards::class, 'reject', self::OPERATOR],
            'operador: conferir os livros' => [Operator\Health::class, 'check', self::READ],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function everyAction(): array
    {
        return self::named(fn (array $entry): bool => true);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function confirmedActions(): array
    {
        return self::named(fn (array $entry): bool => in_array($entry[2], [self::CONFIRMED, self::OPERATOR], true));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function operatorActions(): array
    {
        return self::named(fn (array $entry): bool => $entry[2] === self::OPERATOR);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function simulatorActions(): array
    {
        return self::named(fn (array $entry): bool => $entry[2] === self::SIMULATOR);
    }

    /**
     * @return array<string, array{string}>
     */
    private static function named(Closure $filter): array
    {
        $names = array_keys(array_filter(self::actions(), $filter));

        return array_combine($names, array_map(fn (string $name): array => [$name], $names));
    }

    /**
     * Monta o cenário em que a ação tem o que fazer e devolve a tela já no passo dela.
     *
     * @return array{Testable, list<int|string>}
     */
    private function prepare(string $name): array
    {
        return match ($name) {
            'abrir conta' => $this->openingScreen(),
            'saldo: atualizar' => [$this->screen(Account\Index::class), []],
            'depósito' => [$this->screen(Simulator\Index::class)->set('amount', '10,00'), []],
            'avançar dias' => [$this->screen(Simulator\Index::class)->set('days', '1'), []],
            'transferência: conferir' => [$this->transferScreen(), []],
            'transferência: voltar', 'transferência: confirmar', 'transferência: outra' => [$this->transferScreen()->call('review'), []],
            'Pix: procurar' => [$this->pixScreen(), []],
            'Pix: conferir' => [$this->pixScreen()->call('find')->set('amount', '10,00'), []],
            'Pix: voltar', 'Pix: enviar', 'Pix: outro' => [$this->pixScreen()->call('find')->set('amount', '10,00')->call('review'), []],
            'chave: cadastrar' => [$this->screen(Pix\Keys::class)->set('type', PixKeyType::Email->value), []],
            'chave: remover' => [$this->screen(Pix\Keys::class), [$this->keyOf($this->marina)->id]],
            'limite Pix' => [$this->screen(Pix\Limits::class)->set('day', '100,00'), ['day']],
            'código Pix: gerar' => $this->receiveScreen(),
            'Pix de fora' => [$this->screen(Pix\ReceiveFromOutside::class)->set('amount', '10,00'), []],
            'devolução' => $this->refundScreen(),
            'saque: pedir', 'saque: fechar' => [$this->withdrawalForm()->set('amount', '50,00'), []],
            'saque: tudo' => [$this->withdrawalForm(), []],
            'saque: abrir formulário', 'saque: abrir conta bancária', 'saque: atualizar' => [$this->screen(Withdrawals\Index::class), []],
            'saque: cancelar', 'saque: liquidar', 'saque: recusar' => $this->pendingWithdrawal(),
            'conta bancária: salvar' => [$this->bankAccountForm(), []],
            'conta bancária: usar outra', 'conta bancária: apagar' => $this->savedAccount(),
            'conta bancária: escolher banco' => [$this->screen(Withdrawals\AccountForm::class), ['001', 'Banco do Brasil']],
            'conta bancária: trocar banco', 'conta bancária: fechar' => [$this->screen(Withdrawals\AccountForm::class), []],
            'conta bancária: aba' => [$this->screen(Withdrawals\AccountForm::class), ['saved']],
            'extrato: limpar', 'extrato: imprimir', 'extrato: CSV' => [$this->screen(Statement\Index::class), []],
            'empréstimo: simular' => [$this->screen(Loans\Index::class)->set('amount', '1.000,00'), []],
            'empréstimo: contratar' => [Livewire::actingAs($this->marina)->withQueryParams(['sistema' => AmortizationSystem::Price->value, 'valor' => '100000', 'parcelas' => '12'])->test(Loans\Contract::class), []],
            'empréstimo: pagar parcela' => $this->dueInstallment(),
            'acordo: calcular', 'acordo: propor à vista', 'acordo: propor parcelado' => [$this->screen(Debts\Propose::class, ['loan' => $this->loanOfTheExample($this->marina)->id]), []],
            'acordo: aceitar' => [$this->screen(Debts\Show::class, ['agreement' => $this->proposal()->id]), []],
            'acordo: pagar parcela' => $this->dueAgreementInstallment(),
            'consórcio: entrar' => [$this->screen(Consortium\GroupShow::class, ['group' => $this->group()]), []],
            'consórcio: pagar parcela' => [$this->screen(Consortium\QuotaShow::class, ['quota' => $this->quota()]), [1]],
            'consórcio: lance' => [$this->screen(Consortium\QuotaShow::class, ['quota' => $this->quota()])->set('installments', '1'), []],
            'consórcio: cancelar lance' => [$this->screen(Consortium\QuotaShow::class, ['quota' => $this->quota()])->set('installments', '1')->call('bid'), []],
            'consórcio: assembleia' => $this->assemblyButton(),
            'cartão: pedir' => [$this->screen(Cards\Index::class), []],
            'cartão: bloquear', 'cartão: desbloquear', 'cartão: receber crédito', 'cartão: comprar', 'cartão: loja confirma', 'cartão: loja cancela', 'cartão: loja estorna', 'cartão: cliente cancela', 'fatura: pagar' => $this->cardScreen($name),
            'operador: bloquear' => [$this->operatorScreen()->set('note', self::NOTE), []],
            'operador: desbloquear' => $this->blockedAccount(),
            'contestação: situação', 'contestação: relato', 'contestação: voltar', 'contestação: abrir', 'contestação: desistir' => $this->contestScreen($name),
            'operador: ver análise', 'operador: aprovar', 'operador: rejeitar' => $this->queue(Operator\Reviews\Index::class, $this->heldTransfer(), isOpening: $name === 'operador: ver análise'),
            'operador: ver contestação', 'operador: aceitar contestação', 'operador: não aceitar contestação' => $this->queue(Operator\Contestations\Index::class, $this->contestedPix(), isOpening: $name === 'operador: ver contestação'),
            'compra contestada: motivo', 'compra contestada: relato', 'compra contestada: voltar', 'compra contestada: abrir' => $this->disputeScreen($name),
            'operador: ver compra contestada', 'operador: a favor do cliente', 'operador: contra o cliente' => $this->queue(Operator\Contestations\Cards::class, $this->contestedPurchase(), isOpening: $name === 'operador: ver compra contestada'),
            'operador: conferir os livros' => [Livewire::actingAs($this->operator())->test(Operator\Health::class), []],
            default => $this->fail("Ação sem cenário: {$name}."),
        };
    }

    /**
     * @param  class-string<Component>  $component
     * @param  array<string, mixed>  $parameters
     */
    private function screen(string $component, array $parameters = []): Testable
    {
        return Livewire::actingAs($this->marina)->test($component, $parameters);
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function cardScreen(string $name): array
    {
        $card = $this->cardOf($this->marina);

        if (in_array($name, ['cartão: loja confirma', 'cartão: loja cancela', 'cartão: cliente cancela'], true)) {
            return [$this->screen(Cards\Index::class), [$this->authorizePurchase($card, 1000)->id]];
        }

        if (in_array($name, ['cartão: loja estorna', 'cartão: receber crédito', 'fatura: pagar'], true)) {
            $purchase = $this->buy($card, 1000);
        }

        if ($name === 'cartão: loja estorna') {
            return [$this->screen(Cards\Index::class)->set('refundPurchaseId', (string) $purchase->id)->set('refundAmount', '10,00'), []];
        }

        if ($name === 'fatura: pagar') {
            $this->advance(6);

            return [$this->screen(Cards\Invoice::class, ['invoice' => $this->invoice($card, 1)->id]), []];
        }

        if ($name === 'cartão: receber crédito') {
            $this->advance(6);
            app(CardInvoiceService::class)->pay($this->invoice($card, 1), $this->confirmation());
            $this->refundPurchase($purchase, 1000);
        }

        if ($name === 'cartão: desbloquear') {
            app(CardService::class)->block($card, $this->marina);
        }

        return [$this->screen(Cards\Index::class)->set('merchant', 'Mercado')->set('amount', '10,00'), []];
    }

    private function operatorScreen(): Testable
    {
        return Livewire::actingAs($this->operator())->test(Operator\Accounts\Show::class, ['wallet' => $this->walletOf($this->marina)->id]);
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function blockedAccount(): array
    {
        $block = $this->block($this->marina, BlockType::Outbound);

        return [$this->operatorScreen()->set("releaseNotes.{$block->id}", self::NOTE), [$block->id]];
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function openingScreen(): array
    {
        $this->marina = $this->holder('Clara Mota');
        $screen = $this->screen(Account\Open::class)->set('zipCode', '01310-100');

        foreach (['street' => 'Avenida Paulista', 'number' => '1000', 'neighborhood' => 'Bela Vista', 'city' => 'São Paulo', 'state' => 'SP', 'acceptsTerms' => true] as $field => $value) {
            $screen->set($field, $value);
        }

        return [$screen, []];
    }

    private function transferScreen(): Testable
    {
        return $this->screen(Transfer\Index::class)->set('number', $this->walletOf($this->bruno)->number)->set('amount', '10,00');
    }

    private function keyOf(User $user): PixKeyRegistration
    {
        return app(PixKeyService::class)->register($this->walletOf($user), PixKeyType::Email);
    }

    private function pixScreen(): Testable
    {
        return $this->screen(Pix\Index::class)->set('code', $this->keyOf($this->bruno)->key);
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function receiveScreen(): array
    {
        $this->keyOf($this->marina);

        return [$this->screen(Pix\Receive::class)->set('amount', '10,00'), []];
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function refundScreen(): array
    {
        $directory = app(PixDirectoryService::class);
        $registered = $this->keyOf($this->marina);
        $destination = PixKey::fromStored($registered->key);
        $payment = app(PixPaymentService::class)->send($this->walletOf($this->bruno), $destination, $directory->find($destination)?->registrationId, 5000, PixOrigin::Key, 'recebido', $this->confirmation());

        return [$this->screen(Pix\Refund::class, ['payment' => $payment->id])->set('amount', '10,00'), []];
    }

    private function pixOfMarina(): PixPayment
    {
        $destination = PixKey::fromStored($this->keyOf($this->bruno)->key);

        return app(PixPaymentService::class)->send($this->walletOf($this->marina), $destination, app(PixDirectoryService::class)->find($destination)?->registrationId, 5000, PixOrigin::Key, 'golpe', $this->confirmation());
    }

    private function contestedPix(): int
    {
        return app(PixMedService::class)->open($this->walletOf($this->marina), $this->pixOfMarina(), MedSituation::Scam, '', $this->marina)->id;
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function contestScreen(string $name): array
    {
        if ($name === 'contestação: desistir') {
            $this->contestedPix();

            return [$this->screen(Pix\Contest::class, ['payment' => (int) PixPayment::query()->value('id')]), []];
        }

        $screen = $this->screen(Pix\Contest::class, ['payment' => $this->pixOfMarina()->id])->set('situation', MedSituation::Scam->value);

        return [match ($name) {
            'contestação: situação' => $screen,
            'contestação: abrir' => $screen->call('choose')->call('review'),
            default => $screen->call('choose'),
        }, []];
    }

    private function contestedPurchase(): int
    {
        return app(CardDisputeService::class)->open($this->buy($this->cardOf($this->marina), 1000), DisputeReason::NotReceived, 1000, '', $this->marina)->id;
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function disputeScreen(string $name): array
    {
        $screen = $this->screen(Cards\Dispute::class, ['purchase' => $this->buy($this->cardOf($this->marina), 1000)->id])->set('reason', DisputeReason::NotReceived->value);

        return [match ($name) {
            'compra contestada: motivo' => $screen,
            'compra contestada: abrir' => $screen->call('choose')->call('review'),
            default => $screen->call('choose'),
        }, []];
    }

    private function heldTransfer(): int
    {
        config(['fraud.screening' => true]);

        try {
            app(WalletService::class)->transfer($this->walletOf($this->marina), $this->walletOf($this->bruno), 250000, 'segurada', $this->confirmation());
            $this->fail('A transferência deveria ficar em conferência.');
        } catch (OperationHeldException) {
            return FraudReview::query()->sole()->id;
        }
    }

    /**
     * @param  class-string<Component>  $component
     * @return array{Testable, list<int|string>}
     */
    private function queue(string $component, int $caseId, bool $isOpening): array
    {
        $screen = Livewire::actingAs($this->operator())->test($component);

        return $isOpening ? [$screen, [$caseId]] : [$screen->call('open', $caseId)->set('note', self::NOTE), []];
    }

    private function bankAccount(bool $isActive = true): BankAccount
    {
        return BankAccount::query()->create([
            'business_id' => $this->marina->business_id,
            'bank_code' => '001',
            'bank_name' => 'Banco do Brasil',
            'agency' => '1234',
            'account' => '56789-0',
            'holder_name' => $this->marina->name,
            'holder_document' => '52998224725',
            'is_active' => $isActive,
        ]);
    }

    private function withdrawalForm(): Testable
    {
        $this->bankAccount();

        return $this->screen(Withdrawals\Form::class);
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function pendingWithdrawal(): array
    {
        $withdrawal = app(WalletService::class)->requestWithdrawal(
            $this->walletOf($this->marina),
            5000,
            (int) WithdrawalMethod::query()->where('code', 'pix')->value('id'),
            $this->bankAccount(),
            'pendente',
            $this->confirmation(),
        );

        return [$this->screen(Withdrawals\Index::class), [$withdrawal->id]];
    }

    private function bankAccountForm(): Testable
    {
        $screen = $this->screen(Withdrawals\AccountForm::class);

        foreach (['selectedBankCode' => '001', 'selectedBankName' => 'Banco do Brasil', 'agency' => '1234', 'account' => '56789-0', 'holderName' => 'Marina Costa', 'holderDocument' => '529.982.247-25'] as $field => $value) {
            $screen->set($field, $value);
        }

        return $screen;
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function savedAccount(): array
    {
        $this->bankAccount();
        $saved = $this->bankAccount(false);

        return [$this->screen(Withdrawals\AccountForm::class), [$saved->id]];
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function dueInstallment(): array
    {
        $loan = $this->borrow($this->marina);
        LoanInstallment::query()->where('loan_id', $loan->id)->where('number', 1)->update(['due_date' => app(BusinessDate::class)->today()]);

        return [$this->screen(Loans\Show::class, ['loan' => $loan->id]), [1]];
    }

    private function proposal(): DebtAgreement
    {
        $agreement = $this->proposeInInstallments($this->loanOfTheExample($this->marina));
        $this->deposit($this->marina, 100000);

        return $agreement;
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function dueAgreementInstallment(): array
    {
        $agreement = $this->accept($this->proposal());
        $this->agreementInstallment($agreement, 1)->update(['due_date' => app(BusinessDate::class)->today()]);

        return [$this->screen(Debts\Show::class, ['agreement' => $agreement->id]), [1]];
    }

    private function group(): int
    {
        return app(ConsortiumService::class)->openGroup('Grupo de teste', 120000, 6, 6, app(BusinessDate::class)->today()->addDays(10))->id;
    }

    private function quota(): int
    {
        $group = ConsortiumGroup::query()->findOrFail($this->group());

        return app(ConsortiumService::class)->join($this->walletOf($this->marina), $group, 6)->id;
    }

    /**
     * @return array{Testable, list<int|string>}
     */
    private function assemblyButton(): array
    {
        $this->quota();

        return [$this->screen(Consortium\HoldAssembly::class, ['group' => (int) ConsortiumGroup::query()->value('id')]), []];
    }

    /**
     * @return array<string, list<string>>
     */
    private function ledger(): array
    {
        return $this->snapshot(['ledger_transactions', 'ledger_entries']);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Bank;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Http\Middleware\EnsureAccountIsOpen;
use App\Livewire\Cards;
use App\Livewire\Pix;
use App\Livewire\Withdrawals;
use App\Models\BankAccount;
use App\Models\ConsortiumGroup;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Models\WithdrawalMethod;
use App\Services\Bank\BusinessDate;
use App\Services\Consortium\ConsortiumService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixPaymentService;
use App\Services\Wallet\WalletService;
use FilesystemIterator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use Tests\Concerns\WithDatabaseSnapshot;
use Tests\Feature\Cards\WithCards;
use Tests\Feature\Debts\WithAgreements;
use Tests\TestCase;

/**
 * Trocar o identificador não alcança o que é de outra pessoa. A dona abre o mesmo endereço antes, para o 404 não vir
 * de um recurso que nem existe.
 */
final class IsolationTest extends TestCase
{
    use RefreshDatabase;
    use WithAgreements;
    use WithCards;
    use WithDatabaseSnapshot;

    // Grupo e assembleia são de todos os participantes e de quem quer entrar.
    private const array SHARED_ROUTES = ['consortium.group', 'consortium.assembly'];

    private const array PRIVATE_ROUTES = ['receipt.show', 'loans.show', 'debts.propose', 'debts.show', 'consortium.quota', 'pix.refund', 'pix.contest', 'cards.invoice', 'cards.dispute'];

    private const array ACTIONS = [
        'compra: confirmar' => [Cards\Index::class, 'capture', 'purchase'],
        'compra: cancelar' => [Cards\Index::class, 'cancel', 'purchase'],
        'compra: cancelar como cliente' => [Cards\Index::class, 'cancelPurchase', 'purchase'],
        'chave: remover' => [Pix\Keys::class, 'remove', 'key'],
        'saque: cancelar' => [Withdrawals\Index::class, 'cancel', 'withdrawal'],
        'saque: liquidar' => [Withdrawals\Index::class, 'settle', 'withdrawal'],
        'saque: recusar' => [Withdrawals\Index::class, 'reject', 'withdrawal'],
        'conta bancária: usar' => [Withdrawals\AccountForm::class, 'selectSavedAccount', 'bankAccount'],
        'conta bancária: apagar' => [Withdrawals\AccountForm::class, 'deleteSavedAccount', 'bankAccount'],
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
        session()->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_every_bank_address_with_an_identifier_is_in_the_matrix(): void
    {
        $found = [];

        foreach (Route::getRoutes() as $route) {
            if (in_array(EnsureAccountIsOpen::class, $route->gatherMiddleware(), true) && $route->parameterNames() !== []) {
                $found[] = $route->getName();
            }
        }

        $this->assertEqualsCanonicalizing([...self::PRIVATE_ROUTES, ...self::SHARED_ROUTES], $found);
    }

    public function test_every_action_that_takes_an_identifier_is_in_the_matrix(): void
    {
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Livewire'), FilesystemIterator::SKIP_DOTS)) as $file) {
            $class = 'App\\Livewire\\'.str_replace('/', '\\', substr($file->getPathname(), strlen(app_path('Livewire')) + 1, -4));

            // As telas da loja não entram: ficaram como estavam.
            if (preg_match('/Livewire\\\\(Account|Cards|Consortium|Debts|Loans|Pix|Receipt|Refunds|Simulator|Statement|Transfer|Withdrawals|Parameters)\\\\/', $class) !== 1 || ! class_exists($class) || ! is_subclass_of($class, Component::class)) {
                continue;
            }

            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $takesId = array_filter($method->getParameters(), fn ($parameter): bool => preg_match('/(^id|Id)$/', $parameter->getName()) === 1);

                if (str_starts_with((string) $method->getFileName(), app_path()) && $takesId !== [] && ! str_starts_with($method->getName(), 'mount')) {
                    $found[] = "{$class}::{$method->getName()}";
                }
            }
        }

        $this->assertEqualsCanonicalizing(array_map(fn (array $action): string => "{$action[0]}::{$action[1]}", array_values(self::ACTIONS)), $found);
    }

    #[DataProvider('privateRoutes')]
    public function test_the_address_of_someone_else_does_not_exist(string $route): void
    {
        $url = route($route, $this->resourceOfMarina($route));

        $this->actingAs($this->marina)->get($url)->assertOk();
        $this->actingAs($this->bruno)->get($url)->assertNotFound();
    }

    public function test_who_paid_a_pix_does_not_refund_it(): void
    {
        $url = route('pix.refund', $this->resourceOfMarina('pix.refund'));
        $carla = User::query()->where('name', 'Carla Luz')->sole();

        $this->actingAs($carla)->get($url)->assertNotFound();
    }

    #[DataProvider('actions')]
    public function test_the_action_with_the_identifier_of_someone_else_does_not_exist(string $name): void
    {
        [$component, $method, $resource] = self::ACTIONS[$name];
        $id = $this->{"{$resource}OfMarina"}();
        // Bruno tem o seu, ativo: a tentativa não pode mexer nem no dela nem no dele.
        $this->bankAccount($this->bruno, true);
        $screen = Livewire::actingAs($this->bruno)->test($component);
        $everything = $this->snapshot();

        $screen->call($method, $id)->assertStatus(404);

        $this->assertSame($everything, $this->snapshot());
    }

    public function test_the_store_does_not_refund_a_purchase_of_someone_else(): void
    {
        $this->cardOf($this->bruno);
        $purchase = $this->buy($this->cardOf($this->marina), 1000);
        $screen = Livewire::actingAs($this->bruno)->test(Cards\Index::class)->set('refundPurchaseId', (string) $purchase->id)->set('refundAmount', '1,00');
        $everything = $this->snapshot();

        $screen->call('refund')->assertStatus(404);

        $this->assertSame($everything, $this->snapshot());
    }

    public function test_without_an_open_account_every_money_screen_leads_to_the_opening(): void
    {
        $visitor = $this->holder('Sem Conta');
        $visited = 0;

        foreach (Route::getRoutes() as $route) {
            if (! in_array(EnsureAccountIsOpen::class, $route->gatherMiddleware(), true) || in_array(EnsureAccountIsOpen::class, $route->excludedMiddleware(), true)) {
                continue;
            }

            $url = route((string) $route->getName(), array_fill_keys($route->parameterNames(), 1));
            $this->actingAs($visitor)->get($url)->assertRedirect(route('account.open'));
            $visited++;
        }

        $this->assertGreaterThan(20, $visited);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function privateRoutes(): array
    {
        return array_combine(self::PRIVATE_ROUTES, array_map(fn (string $route): array => [$route], self::PRIVATE_ROUTES));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function actions(): array
    {
        return array_combine(array_keys(self::ACTIONS), array_map(fn (string $name): array => [$name], array_keys(self::ACTIONS)));
    }

    private function resourceOfMarina(string $route): int
    {
        return match ($route) {
            'receipt.show' => LedgerTransaction::query()->oldest('id')->firstOrFail()->id,
            'loans.show' => $this->borrow($this->marina)->id,
            'debts.propose' => $this->loanOfTheExample($this->marina)->id,
            'debts.show' => $this->proposeCash($this->loanOfTheExample($this->marina))->id,
            'consortium.quota' => $this->quotaOfMarina(),
            'pix.refund' => $this->pixReceivedByMarina(),
            'pix.contest' => $this->pixSentByMarina(),
            'cards.invoice' => $this->cardOf($this->marina)->openInvoice()->id,
            'cards.dispute' => $this->purchaseOfMarina(),
            default => $this->fail("Endereço sem cenário: {$route}."),
        };
    }

    private function quotaOfMarina(): int
    {
        $consortium = app(ConsortiumService::class);
        $group = $consortium->openGroup('Grupo de teste', 120000, 6, 6, app(BusinessDate::class)->today()->addDays(10));

        return $consortium->join($this->walletOf($this->marina), ConsortiumGroup::query()->findOrFail($group->id), 6)->id;
    }

    private function pixReceivedByMarina(): int
    {
        $carla = $this->holderWithAccount('Carla Luz', 10000);
        $key = PixKey::fromStored(app(PixKeyService::class)->register($this->walletOf($this->marina), PixKeyType::Email)->key);

        return app(PixPaymentService::class)->send(
            $this->walletOf($carla), $key, app(PixDirectoryService::class)->find($key)?->registrationId, 5000, PixOrigin::Key, 'recebido', $this->confirmation(),
        )->id;
    }

    /**
     * Para Bruno, que recebeu: nem ele abre a contestação de quem pagou.
     */
    private function pixSentByMarina(): int
    {
        $key = PixKey::fromStored(app(PixKeyService::class)->register($this->walletOf($this->bruno), PixKeyType::Email)->key);

        return app(PixPaymentService::class)->send(
            $this->walletOf($this->marina), $key, app(PixDirectoryService::class)->find($key)?->registrationId, 5000, PixOrigin::Key, 'enviado', $this->confirmation(),
        )->id;
    }

    private function purchaseOfMarina(): int
    {
        // Bruno também tem cartão: a recusa é pela compra, e não por falta de cartão.
        $this->cardOf($this->bruno);

        return $this->authorizePurchase($this->cardOf($this->marina), 1000)->id;
    }

    private function keyOfMarina(): int
    {
        return app(PixKeyService::class)->register($this->walletOf($this->marina), PixKeyType::Email)->id;
    }

    private function withdrawalOfMarina(): int
    {
        return app(WalletService::class)->requestWithdrawal(
            $this->walletOf($this->marina),
            5000,
            (int) WithdrawalMethod::query()->where('code', 'pix')->value('id'),
            $this->bankAccount($this->marina, true),
            'pendente',
            $this->confirmation(),
        )->id;
    }

    private function bankAccountOfMarina(): int
    {
        return $this->bankAccount($this->marina, false)->id;
    }

    private function bankAccount(User $user, bool $isActive): BankAccount
    {
        return BankAccount::query()->create([
            'business_id' => $user->business_id,
            'bank_code' => '001',
            'bank_name' => 'Banco do Brasil',
            'agency' => '1234',
            'account' => '56789-0',
            'holder_name' => $user->name,
            'holder_document' => '52998224725',
            'is_active' => $isActive,
        ]);
    }
}

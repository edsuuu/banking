<?php

declare(strict_types=1);

namespace Tests\Feature\Ledger;

use App\Domain\Ledger\Posting;
use App\Domain\Loans\AmortizationSystem;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Models\BankAccount;
use App\Models\ConsortiumGroup;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalMethod;
use App\Services\Bank\BusinessDate;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardRefundService;
use App\Services\Consortium\BidService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Ledger\LedgerService;
use App\Services\Loans\LoanService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
use App\Services\Wallet\Operations\DepositService;
use App\Services\Wallet\Operations\HoldService;
use App\Services\Wallet\Operations\TransferService;
use App\Services\Wallet\Operations\WithdrawalService;
use App\Services\Wallet\WalletService;
use Closure;
use FilesystemIterator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use Tests\Concerns\WithDatabaseSnapshot;
use Tests\Feature\Cards\WithCards;
use Tests\TestCase;

/**
 * Toda operação pública que recebe chave de idempotência recusa a chave vazia, sem gravar nada.
 */
final class EmptyKeyTest extends TestCase
{
    use RefreshDatabase;
    use WithCards;
    use WithDatabaseSnapshot;

    private const array OPERATIONS = [
        LedgerService::class.'::post',
        WalletService::class.'::deposit',
        WalletService::class.'::addPendingBalance',
        WalletService::class.'::releasePendingBalance',
        WalletService::class.'::transfer',
        WalletService::class.'::requestWithdrawal',
        WalletService::class.'::createHold',
        DepositService::class.'::deposit',
        DepositService::class.'::addPendingBalance',
        DepositService::class.'::releasePendingBalance',
        TransferService::class.'::transfer',
        WithdrawalService::class.'::requestWithdrawal',
        HoldService::class.'::createHold',
        LoanService::class.'::contract',
        PixPaymentService::class.'::send',
        PixPaymentService::class.'::receive',
        PixRefundService::class.'::refund',
        BidService::class.'::place',
        CardPurchaseService::class.'::authorize',
        CardRefundService::class.'::refund',
        CardInvoiceService::class.'::receiveCredit',
    ];

    private User $marina;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount('Marina Costa', 500000);
        $this->bruno = $this->holderWithAccount('Bruno Dias', 500000);
    }

    public function test_every_public_operation_with_a_key_is_in_the_list(): void
    {
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Services'), FilesystemIterator::SKIP_DOTS)) as $file) {
            $class = 'App\\Services\\'.str_replace('/', '\\', substr($file->getPathname(), strlen(app_path('Services')) + 1, -4));

            if (! class_exists($class)) {
                continue;
            }

            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $names = array_map(fn ($parameter): string => $parameter->getName(), $method->getParameters());

                // No diretório Pix, "key" é a chave Pix.
                if (array_intersect($names, ['key', 'operationKey']) !== [] && $class !== PixDirectoryService::class) {
                    $found[] = "{$class}::{$method->getName()}";
                }
            }
        }

        $this->assertEqualsCanonicalizing(self::OPERATIONS, $found);
    }

    #[DataProvider('operationsAndKeys')]
    public function test_an_empty_key_is_refused_and_nothing_is_written(string $operation, string $key): void
    {
        $call = $this->prepare($operation, $key);
        $everything = $this->snapshot();

        try {
            $call();
            $this->fail("{$operation} aceitou a chave '{$key}'.");
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('chave de idempotência', $exception->getMessage());
        }

        $this->assertSame($everything, $this->snapshot());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function operationsAndKeys(): iterable
    {
        foreach (self::OPERATIONS as $operation) {
            $name = substr((string) strrchr($operation, '\\'), 1);
            yield "{$name}, vazia" => [$operation, ''];
            yield "{$name}, só espaços" => [$operation, '   '];
        }
    }

    private function prepare(string $operation, string $key): Closure
    {
        [$class, $method] = explode('::', $operation);
        $service = app($class);
        $wallet = $this->walletOf($this->marina);

        return match ($method) {
            'post' => fn () => $service->post($key, 'deposit', (new Posting)->debit('settlement', 100, 'x')->credit("customer:{$wallet->id}", 100, 'x')),
            'deposit', 'addPendingBalance' => fn () => $service->{$method}($wallet, 100, $key),
            'releasePendingBalance' => $this->pendingToRelease($service, $wallet, $key),
            'transfer' => fn () => $service->transfer($wallet, $this->walletOf($this->bruno), 100, $key, $this->confirmation()),
            'requestWithdrawal' => $this->withdrawal($service, $wallet, $key),
            'createHold' => fn () => $service->createHold($wallet, 100, 'Retenção', $key),
            'contract' => fn () => $service->contract($wallet, AmortizationSystem::Price, 100000, 2, $key, $this->confirmation()),
            'send' => $this->pix($service, $wallet, $key),
            'receive' => fn () => $service->receive($wallet, app(PixDirectoryService::class)->external('rafael@vizinho.example.com') ?? $this->fail('Sem banco de fora.'), 100, $key),
            'refund' => $class === CardRefundService::class ? $this->cardRefundOf($key) : $this->refundOf($service, $wallet, $key),
            'place' => $this->bidOf($service, $wallet, $key),
            'authorize' => $this->purchase($key),
            'receiveCredit' => $this->cardCredit($key),
            default => $this->fail("Operação sem cenário: {$operation}."),
        };
    }

    private function pendingToRelease(object $service, Wallet $wallet, string $key): Closure
    {
        app(WalletService::class)->addPendingBalance($wallet, 1000, 'pendente');

        return fn () => $service->releasePendingBalance($wallet, 100, $key);
    }

    private function withdrawal(object $service, Wallet $wallet, string $key): Closure
    {
        $account = BankAccount::query()->create([
            'business_id' => $wallet->business_id,
            'bank_code' => '001',
            'bank_name' => 'Banco do Brasil',
            'agency' => '1234',
            'account' => '56789-0',
            'holder_name' => 'Marina Costa',
            'holder_document' => '52998224725',
            'is_active' => true,
        ]);
        $method = (int) WithdrawalMethod::query()->where('code', 'pix')->value('id');

        return fn () => $service->requestWithdrawal($wallet, 5000, $method, $account, $key, $this->confirmation());
    }

    private function pix(object $service, Wallet $wallet, string $key): Closure
    {
        $destination = PixKey::fromStored(app(PixKeyService::class)->register($this->walletOf($this->bruno), PixKeyType::Email)->key);
        $registration = app(PixDirectoryService::class)->find($destination)?->registrationId;

        return fn () => $service->send($wallet, $destination, $registration, 100, PixOrigin::Key, $key, $this->confirmation());
    }

    private function refundOf(object $service, Wallet $wallet, string $key): Closure
    {
        $destination = PixKey::fromStored(app(PixKeyService::class)->register($wallet, PixKeyType::Email)->key);
        $payment = app(PixPaymentService::class)->send(
            $this->walletOf($this->bruno), $destination, app(PixDirectoryService::class)->find($destination)?->registrationId, 500, PixOrigin::Key, 'recebido', $this->confirmation(),
        );

        return fn () => $service->refund($wallet, $payment, 100, $key, $this->confirmation());
    }

    private function bidOf(object $service, Wallet $wallet, string $key): Closure
    {
        $consortium = app(ConsortiumService::class);
        $group = $consortium->openGroup('Grupo de teste', 120000, 6, 6, app(BusinessDate::class)->today()->addDays(10));
        $quota = $consortium->join($wallet, ConsortiumGroup::query()->findOrFail($group->id), 6);

        return fn () => $service->place($quota, 1, $key);
    }

    private function purchase(string $key): Closure
    {
        $card = $this->cardOf($this->marina);

        return fn () => $this->authorizePurchase($card, 1000, 1, $key);
    }

    private function cardRefundOf(string $key): Closure
    {
        $purchase = $this->buy($this->cardOf($this->marina), 1000);

        return fn () => $this->refundPurchase($purchase, 1000, $key);
    }

    private function cardCredit(string $key): Closure
    {
        $card = $this->cardOf($this->marina);
        $purchase = $this->buy($card, 1000);
        $this->advance(6);
        app(CardInvoiceService::class)->pay($this->invoice($card, 1), $this->confirmation());
        $this->refundPurchase($purchase, 1000);

        return fn () => app(CardInvoiceService::class)->receiveCredit($card, $key);
    }
}

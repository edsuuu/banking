<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Bank\RecentConfirmation;
use App\Services\Loans\LoanService;
use App\Services\Wallet\Contracts\TransferServiceInterface;
use App\Services\Wallet\Contracts\WithdrawalServiceInterface;
use App\Services\Wallet\Operations\TransferService;
use App\Services\Wallet\Operations\WithdrawalService;
use App\Services\Wallet\WalletService;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

final class RecentConfirmationTest extends TestCase
{
    public function test_it_holds_for_fifteen_minutes(): void
    {
        $this->freezeSecond();
        $confirmedAt = now()->getTimestamp();

        $this->travel(15)->minutes();
        $this->assertNotNull(RecentConfirmation::from($confirmedAt));

        $this->travel(1)->seconds();
        $this->assertNull(RecentConfirmation::from($confirmedAt));
    }

    public function test_who_never_confirmed_has_none(): void
    {
        $this->assertNull(RecentConfirmation::from(null));
    }

    public function test_nobody_builds_one_without_the_check(): void
    {
        $this->assertFalse((new ReflectionClass(RecentConfirmation::class))->isInstantiable());
    }

    /**
     * @param  class-string  $class
     */
    #[DataProvider('outgoingOperations')]
    public function test_every_way_out_requires_one(string $class, string $method): void
    {
        $required = array_filter(
            (new ReflectionMethod($class, $method))->getParameters(),
            fn ($parameter): bool => (string) $parameter->getType() === RecentConfirmation::class && ! $parameter->isOptional(),
        );

        $this->assertCount(1, $required);
    }

    /**
     * @return list<array{class-string, string}>
     */
    public static function outgoingOperations(): array
    {
        return [
            [WalletService::class, 'transfer'],
            [TransferServiceInterface::class, 'transfer'],
            [TransferService::class, 'transfer'],
            [WalletService::class, 'requestWithdrawal'],
            [WithdrawalServiceInterface::class, 'requestWithdrawal'],
            [WithdrawalService::class, 'requestWithdrawal'],
            [LoanService::class, 'contract'],
        ];
    }
}

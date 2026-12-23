<?php

declare(strict_types=1);

namespace Tests\Feature\Pix;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Models\PixPayment;
use App\Models\User;
use App\Services\Bank\RecentConfirmation;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

abstract class PixTestCase extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    protected const string EXTERNAL_KEY = 'rafael@vizinho.example.com';

    protected User $marina;

    protected User $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-23 14:00:00');
        $this->marina = $this->holderWithAccount('Marina Costa', 500000);
        $this->bruno = $this->holderWithAccount('Bruno Dias', 10000);
    }

    protected function confirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('Confirmação vencida.');
    }

    protected function keyOf(User $user, PixKeyType $type = PixKeyType::Email): PixKey
    {
        return PixKey::fromStored(app(PixKeyService::class)->register($this->walletOf($user), $type)->key);
    }

    protected function send(PixKey $key, int $cents, string $operationKey = 'pix-1', ?string $description = null): PixPayment
    {
        return app(PixPaymentService::class)->send(
            $this->walletOf($this->marina),
            $key,
            app(PixDirectoryService::class)->find($key) ?? throw new RuntimeException('Chave sem dono.'),
            $cents,
            PixOrigin::Key,
            $operationKey,
            $this->confirmation(),
            $description,
        );
    }
}

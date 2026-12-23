<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Ledger\Posting;
use App\Models\Business;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Ledger\LedgerService;

trait WithHolders
{
    /** @var array<string, string> */
    protected const array ADDRESS = [
        'zip_code' => '01310-100',
        'street' => 'Avenida Paulista',
        'number' => '1000',
        'complement' => '',
        'neighborhood' => 'Bela Vista',
        'city' => 'São Paulo',
        'state' => 'SP',
    ];

    protected function holder(string $name = 'Marina Costa', ?string $document = null, ?string $phone = null): User
    {
        return User::factory()->create([
            'business_id' => Business::query()->create()->id,
            'name' => $name,
            'document' => $document ?? fake('pt_BR')->unique()->cpf(),
            'phone' => $phone ?? fake('pt_BR')->unique()->numerify('(11) 9####-####'),
        ]);
    }

    protected function holderWithAccount(string $name = 'Marina Costa', int $openingCents = 0): User
    {
        $user = $this->holder($name);
        $wallet = app(OpenAccount::class)->open($user, self::ADDRESS);

        if ($openingCents > 0) {
            app(LedgerService::class)->post("abertura-{$wallet->id}", 'deposit', (new Posting)
                ->debit('settlement', $openingCents, 'Depósito')
                ->credit("customer:{$wallet->id}", $openingCents, 'Depósito'));
        }

        return $user->refresh();
    }

    protected function walletOf(User $user): Wallet
    {
        return Wallet::query()->where('business_id', $user->business_id)->sole();
    }

    protected function cents(User $user, string $kind = 'customer'): int
    {
        return LedgerAccount::query()->where('code', "{$kind}:{$this->walletOf($user)->id}")->sole()->balance_cents;
    }
}

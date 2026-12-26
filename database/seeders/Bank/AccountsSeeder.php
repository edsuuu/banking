<?php

declare(strict_types=1);

namespace Database\Seeders\Bank;

use App\Models\Business;
use App\Models\Plan;
use App\Models\User;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Wallet\WalletService;
use Illuminate\Database\Seeder;
use RuntimeException;

final class AccountsSeeder extends Seeder
{
    /**
     * Três titulares inventados, com conta aberta e um pouco de história. A senha de todos é "password".
     */
    public function run(OpenAccount $openAccount, WalletService $walletService): void
    {
        $joao = User::query()->where('email', 'joao@example.com')->sole();
        $ana = $this->person('Ana Prado', 'ana@example.com', '222.333.444-05', '(11) 97777-0001');
        $bruno = $this->person('Bruno Dias', 'bruno@example.com', '333.444.555-08', '(11) 97777-0002');

        foreach ([[$joao, 500000], [$ana, 150000], [$bruno, 30000]] as [$user, $cents]) {
            $walletService->deposit($openAccount->open($user, [
                'zip_code' => '01310-100',
                'street' => 'Avenida Paulista',
                'number' => (string) (1000 + $user->id),
                'neighborhood' => 'Bela Vista',
                'city' => 'São Paulo',
                'state' => 'SP',
            ]), $cents, 'seed', 'Depósito inicial de exemplo');
        }

        $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('A confirmação do seed venceu.');

        $walletService->transfer($ana->openWallet() ?? throw new RuntimeException('A conta da Ana não abriu.'), $joao->openWallet() ?? throw new RuntimeException('A conta do João não abriu.'), 12050, 'seed', $confirmation);
    }

    private function person(string $name, string $email, string $document, string $phone): User
    {
        return User::factory()->create([
            'business_id' => Business::query()->create([
                'plan_id' => Plan::query()->where('slug', 'starter')->value('id'),
                'trading_name' => $name,
            ])->id,
            'name' => $name,
            'email' => $email,
            'document' => $document,
            'phone' => $phone,
        ]);
    }
}

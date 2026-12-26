<?php

declare(strict_types=1);

namespace Database\Seeders\Bank;

use App\Domain\Pix\PixKeyType;
use App\Models\User;
use App\Services\Pix\PixKeyService;
use Illuminate\Database\Seeder;
use RuntimeException;

final class PixSeeder extends Seeder
{
    private const array KEYS = [
        'joao@example.com' => [PixKeyType::Cnpj, PixKeyType::Email],
        'ana@example.com' => [PixKeyType::Phone, PixKeyType::Random],
        'bruno@example.com' => [PixKeyType::Email],
    ];

    /**
     * Chaves dos titulares de AccountsSeeder, que roda antes. As do banco de fora estão em config/external_bank.php.
     */
    public function run(PixKeyService $keys): void
    {
        foreach (self::KEYS as $email => $types) {
            $wallet = User::query()->where('email', $email)->sole()->openWallet() ?? throw new RuntimeException("A conta de {$email} não abriu.");

            foreach ($types as $type) {
                $keys->register($wallet, $type);
            }
        }
    }
}

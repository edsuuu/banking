<?php

declare(strict_types=1);

namespace Database\Seeders\Bank;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

final class OperatorSeeder extends Seeder
{
    /**
     * Quem trabalha no banco, sem conta aberta. O papel vem pelo mesmo comando de sempre, e a trilha já nasce com um
     * evento. A senha é "password".
     */
    public function run(): void
    {
        User::factory()->create([
            'business_id' => Business::query()->create(['trading_name' => 'Olga Ferraz'])->id,
            'name' => 'Olga Ferraz',
            'email' => 'operadora@example.com',
            'document' => '321.654.986-00',
            'phone' => '(11) 97777-0040',
        ]);

        Artisan::call('bank:operator', ['email' => 'operadora@example.com']);
    }
}

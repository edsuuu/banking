<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Business;
use App\Models\Plan;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // O exemplo é o passado de cada conta, contado em segundos: a triagem veria uma rajada.
        config(['fraud.screening' => false]);

        $this->call([
            PlanSeeder::class,
            WebhookEventSeeder::class,
        ]);

        $starterPlan = Plan::query()->where('slug', 'starter')->first();

        $business = Business::query()->create([
            'plan_id' => $starterPlan?->id,
            'tax_id' => '12.345.678/0001-95',
            'legal_name' => 'João Silva Tecnologia LTDA',
            'trading_name' => 'FinPay Tech',
        ]);

        User::factory()->create([
            'business_id' => $business->id,
            'name' => 'João Silva',
            'email' => 'joao@example.com',
            'password' => Hash::make('password'),
            'document' => '12.345.678/0001-95',
            'phone' => '(11) 99999-9999',
        ]);

        foreach (glob(__DIR__.'/Bank/*.php') as $file) {
            $this->call('Database\\Seeders\\Bank\\'.basename($file, '.php'));
        }
    }
}

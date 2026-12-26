<?php

declare(strict_types=1);

namespace Tests\Feature\Legacy;

use App\Livewire\Settings\Business\Index;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

final class BusinessAddressTest extends TestCase
{
    use RefreshDatabase;

    // O Livewire 4 só manda pedido ao sair do campo com .live antes de .blur.
    public function test_leaving_the_zip_code_field_fills_the_address(): void
    {
        $this->seed();
        $this->actingAs(User::query()->oldest('id')->firstOrFail());
        Http::fake(['brasilapi.com.br/*' => Http::response([
            'cep' => '01001000',
            'street' => 'Praça da Sé',
            'neighborhood' => 'Sé',
            'city' => 'São Paulo',
            'state' => 'SP',
        ])]);

        Livewire::test(Index::class)
            ->assertSeeHtml('wire:model.live.blur="zip_code"')
            ->set('zip_code', '01001-000')
            ->assertSet('street', 'Praça da Sé')
            ->assertSet('state', 'SP');
    }
}

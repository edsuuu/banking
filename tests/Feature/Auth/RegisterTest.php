<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Livewire\Auth\Register;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class RegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_registers_an_example_com_address_without_touching_the_network(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Marina Duarte')
            ->set('email', 'marina@example.com')
            ->set('document', '529.982.247-25')
            ->set('phone', '(11) 98888-7777')
            ->set('password', 'senha-de-teste')
            ->set('password_confirmation', 'senha-de-teste')
            ->set('terms', true)
            ->call('register')
            ->assertHasNoErrors();

        $user = User::query()->where('email', 'marina@example.com')->firstOrFail();

        $this->assertNotNull($user->business_id);
        $this->assertAuthenticatedAs($user);
    }

    public function test_refuses_a_malformed_address(): void
    {
        Livewire::test(Register::class)
            ->set('email', 'marina.example.com')
            ->call('register')
            ->assertHasErrors(['email' => 'email']);
    }
}

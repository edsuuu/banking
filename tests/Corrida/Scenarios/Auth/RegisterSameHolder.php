<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Auth;

use App\Livewire\Auth\Register;
use Livewire\Livewire;
use Tests\Corrida\Scenario;

final class RegisterSameHolder implements Scenario
{
    private const array SPELLINGS = ['529.982.247-25', '52998224725'];

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $screen = Livewire::test(Register::class)
            ->set('name', 'Marina Duarte')
            ->set('email', "marina{$index}@example.com")
            ->set('document', self::SPELLINGS[$index % 2])
            ->set('phone', sprintf('(11) 98888-%04d', $index))
            ->set('password', 'senha-de-teste')
            ->set('password_confirmation', 'senha-de-teste')
            ->set('terms', true)
            ->call('register');

        return ['outcome' => $screen->errors()->isEmpty() ? 'cadastrou' : 'recusado'];
    }
}

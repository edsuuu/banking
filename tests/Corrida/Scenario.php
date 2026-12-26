<?php

declare(strict_types=1);

namespace Tests\Corrida;

interface Scenario
{
    /**
     * Roda dentro de um processo próprio. Exceção que não for tratada aqui derruba o teste.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function run(int $index, array $arguments): array;
}

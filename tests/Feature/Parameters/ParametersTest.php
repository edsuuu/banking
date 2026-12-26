<?php

declare(strict_types=1);

namespace Tests\Feature\Parameters;

use App\Services\Bank\ParameterList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class ParametersTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    public function test_every_number_in_the_bank_configs_is_listed_with_source_and_date(): void
    {
        foreach (ParameterList::CONFIGS as $config) {
            $listed = array_keys(config("{$config}.parameters.items", []));
            $numbers = array_filter(Arr::dot(Arr::except(config($config, []), 'parameters')), is_numeric(...));

            $this->assertSame([], array_values(array_diff(array_keys($numbers), $listed)), "Número em config/{$config}.php fora da tela Parâmetros.");

            foreach (config("{$config}.parameters.items", []) as $key => $item) {
                $this->assertNotNull(config("{$config}.{$key}"), "{$config}.{$key} não existe.");
                $this->assertNotEmpty($item['label']);
                $this->assertNotEmpty($item['source']);
                $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $item['checked_at']);
            }
        }
    }

    public function test_the_screen_shows_value_source_and_date(): void
    {
        $this->actingAs($this->holderWithAccount())->get('/parametros')
            ->assertOk()
            ->assertSeeInOrder(['Confirmação de identidade', '15 minutos', 'Definido pelo projeto', '23/12/2026'])
            ->assertSee('R$ 50,00');
    }

    public function test_a_new_phase_shows_up_by_its_config_with_money_and_rate_formatted(): void
    {
        config(['loans' => [
            'iof_daily_ppm' => 82,
            'monthly_rate_ppm' => 29000,
            'limit_cents' => 1234567,
            'parameters' => ['title' => 'Empréstimo', 'items' => [
                'iof_daily_ppm' => ['label' => 'IOF diário', 'unit' => 'ppm', 'suffix' => 'ao dia', 'source' => 'Decreto', 'url' => 'https://www.example.com/decreto', 'checked_at' => '2026-12-23'],
                'monthly_rate_ppm' => ['label' => 'Taxa', 'unit' => 'ppm', 'suffix' => 'ao mês', 'source' => 'Projeto', 'checked_at' => '2026-12-23'],
                'limit_cents' => ['label' => 'Limite', 'unit' => 'cents', 'source' => 'Projeto', 'checked_at' => '2026-12-23'],
            ]],
        ]]);

        $this->actingAs($this->holderWithAccount())->get('/parametros')
            ->assertSeeInOrder(['Empréstimo', 'IOF diário', '0,0082% ao dia', '2,9% ao mês', 'R$ 12.345,67'])
            ->assertSee('https://www.example.com/decreto', false);
    }
}

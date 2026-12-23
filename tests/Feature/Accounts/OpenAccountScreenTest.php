<?php

declare(strict_types=1);

namespace Tests\Feature\Accounts;

use App\Livewire\Account\Open;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class OpenAccountScreenTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    /**
     * @return array<string, array{string}>
     */
    public static function moneyPages(): array
    {
        return ['conta' => ['/conta'], 'extrato' => ['/extrato'], 'transferir' => ['/transferir'], 'saques' => ['/withdrawals']];
    }

    #[DataProvider('moneyPages')]
    public function test_without_an_open_account_every_money_page_leads_to_the_opening(string $uri): void
    {
        $this->actingAs($this->holder())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get($uri)
            ->assertRedirect('/conta/abrir');
    }

    #[DataProvider('moneyPages')]
    public function test_with_an_open_account_the_page_responds_and_shows_the_study_notice(string $uri): void
    {
        $this->actingAs($this->holderWithAccount())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get($uri)
            ->assertOk()
            ->assertSee('não liga ao Pix real nem ao Banco Central');
    }

    public function test_the_opening_shows_who_is_the_holder(): void
    {
        $this->actingAs($this->holder('Marina Costa', '529.982.247-25', '(11) 98888-7777'))
            ->get('/conta/abrir')
            ->assertOk()
            ->assertSee(['Marina Costa', '529.982.247-25', '(11) 98888-7777', 'não liga ao Pix real nem ao Banco Central']);
    }

    public function test_who_already_has_an_account_goes_to_it(): void
    {
        $this->actingAs($this->holderWithAccount())->get('/conta/abrir')->assertRedirect('/conta');
    }

    public function test_opening_needs_the_address_and_the_acceptance(): void
    {
        Livewire::actingAs($this->holder())->test(Open::class)
            ->set('state', 'XX')
            ->set('zipCode', '123')
            ->call('open')
            ->assertHasErrors(['zipCode', 'street', 'number', 'neighborhood', 'city', 'state', 'acceptsTerms']);

        $this->assertDatabaseCount('ledger_accounts', 0);
    }

    public function test_the_zip_code_fills_the_address(): void
    {
        Http::fake(['brasilapi.com.br/*' => Http::response(['cep' => '01310100', 'street' => 'Avenida Paulista', 'neighborhood' => 'Bela Vista', 'city' => 'São Paulo', 'state' => 'SP'])]);

        Livewire::actingAs($this->holder())->test(Open::class)
            ->set('zipCode', '01310-100')
            ->assertSet('street', 'Avenida Paulista')
            ->assertSet('state', 'SP')
            ->assertHasNoErrors();
    }

    public function test_the_account_opens_with_the_zip_code_service_down(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $user = $this->holder();

        $this->fillAndOpen($user)->assertHasNoErrors()->assertRedirect('/conta');

        $this->assertTrue($this->walletOf($user)->isOpen());
        $this->assertDatabaseHas('addresses', ['business_id' => $user->business_id, 'state' => 'SP']);
    }

    public function test_the_zip_code_search_gives_up_in_three_seconds_and_the_typed_address_stays(): void
    {
        $timeouts = [];
        Http::fake(function (Request $request, array $options) use (&$timeouts) {
            $timeouts[parse_url($request->url(), PHP_URL_HOST)] = $options['timeout'];

            return Http::failedConnection('cURL error 28: Operation timed out')($request, $options);
        });

        Livewire::actingAs($this->holder())->test(Open::class)
            ->set('street', 'Rua digitada à mão')
            ->set('zipCode', '01310-100')
            ->assertSet('street', 'Rua digitada à mão')
            ->assertSee('Digite o endereço');

        $this->assertSame(['brasilapi.com.br', 'viacep.com.br'], array_keys($timeouts));
        $this->assertGreaterThan(0, min($timeouts));
        $this->assertLessThanOrEqual(3, array_sum($timeouts));
    }

    public function test_a_double_click_opens_one_account(): void
    {
        $user = $this->holder();

        $screen = $this->fillAndOpen($user);
        $number = $this->walletOf($user)->number;
        $screen->call('open')->assertHasNoErrors()->assertRedirect('/conta');

        $this->assertSame($number, $this->walletOf($user)->number);
        $this->assertDatabaseCount('wallets', 1);
    }

    private function fillAndOpen(User $user): Testable
    {
        Http::fake(['*' => Http::failedConnection()]);

        return Livewire::actingAs($user)->test(Open::class)
            ->set('zipCode', '01310-100')
            ->set('street', 'Avenida Paulista')
            ->set('number', '1000')
            ->set('neighborhood', 'Bela Vista')
            ->set('city', 'São Paulo')
            ->set('state', 'sp')
            ->set('acceptsTerms', true)
            ->call('open');
    }
}

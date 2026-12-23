<?php

declare(strict_types=1);

namespace Tests\Feature\Withdrawals;

use App\Livewire\Withdrawals\AccountForm;
use App\Models\BankAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

final class AccountFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        $this->seed();
        $this->actingAs(User::query()->firstOrFail());
    }

    public function test_finds_a_bank_by_code_or_name_without_any_http_request(): void
    {
        $form = Livewire::test(AccountForm::class);

        $form->set('bankSearch', 'itau')->assertSee('Itaú');
        $form->set('bankSearch', '260')->assertSee('Nubank');
        $form->set('bankSearch', 'banco que não existe')->assertSee('Nenhum banco encontrado');

        Http::assertNothingSent();
    }

    public function test_saves_the_account_and_closes_the_modal(): void
    {
        Livewire::test(AccountForm::class)
            ->call('selectBank', '260', 'Nubank')
            ->set('agency', '0001')
            ->set('account', '12345-6')
            ->set('holderName', 'Marina Duarte')
            ->set('holderDocument', '529.982.247-25')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertDispatched('account-updated')
            ->assertDispatched('closeModal');

        $account = BankAccount::query()->sole();

        $this->assertSame('260', $account->bank_code);
        $this->assertTrue($account->is_active);
    }
}

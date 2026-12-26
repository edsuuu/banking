<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Livewire\Auth\Register;
use App\Models\Business;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class RegisterTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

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

    public function test_the_browser_cannot_turn_the_form_into_a_google_registration(): void
    {
        foreach (['isSocial' => true, 'google_id' => 'g-atacante'] as $property => $value) {
            try {
                Livewire::test(Register::class)->set($property, $value);
                $this->fail("A propriedade {$property} aceitou o valor do navegador.");
            } catch (PublicPropertyNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_email_of_another_person_is_refused_and_her_account_stays_as_it_was(): void
    {
        $ana = $this->holderWithAccount('Ana Prado', 137950);

        $this->fillForm()
            ->set('email', $ana->email)
            ->set('password', 'senha-de-teste')
            ->set('password_confirmation', 'senha-de-teste')
            ->call('register')
            ->assertHasErrors(['email' => 'unique']);

        $this->assertUntouched($ana);
    }

    public function test_a_google_registration_never_takes_someone_who_already_has_a_business(): void
    {
        $ana = $this->holderWithAccount('Ana Prado', 137950);
        $this->comesFromGoogle($ana->email);

        $this->fillForm()->call('register')->assertHasErrors(['email' => 'unique']);

        $this->assertUntouched($ana);
    }

    public function test_the_google_email_wins_over_the_one_sent_by_the_browser(): void
    {
        $another = User::factory()->create(['email' => 'outra@example.com']);
        $this->comesFromGoogle('clara@example.com');

        $this->fillForm()->set('email', $another->email)->call('register')->assertHasNoErrors();

        $this->assertAuthenticatedAs(User::query()->where('email', 'clara@example.com')->where('google_id', 'g-clara')->sole());
        $this->assertEquals($another->refresh()->only('google_id', 'business_id'), ['google_id' => null, 'business_id' => null]);
    }

    public function test_who_came_from_google_without_a_business_completes_the_same_user(): void
    {
        $pending = User::factory()->create(['email' => 'clara@example.com']);
        $this->comesFromGoogle('clara@example.com');

        $this->fillForm()->assertSee('Finalizar Cadastro')->assertDontSee('Senha de Acesso')->call('register')->assertHasNoErrors();

        $this->assertAuthenticatedAs($pending);
        $this->assertNotNull($pending->refresh()->business_id);
        $this->assertSame('g-clara', $pending->google_id);
        $this->assertFalse(session()->has('social_user'));
    }

    // Duas abas concluem o mesmo cadastro: a que chega depois da validação da outra não troca o negócio.
    public function test_a_business_linked_in_the_middle_of_the_registration_is_not_replaced(): void
    {
        $pending = User::factory()->create(['email' => 'clara@example.com']);
        $this->comesFromGoogle('clara@example.com');
        $screen = $this->fillForm();

        Business::created(function (Business $business) use ($pending): void {
            User::query()->whereKey($pending->id)->update(['business_id' => $business->id]);
        });

        $screen->call('register')->assertHasErrors('email');

        $this->assertGuest();
        $this->assertNull($pending->refresh()->google_id);
    }

    #[TestWith(['529.982.247-25', '(11) 97777-0009', 'document'])]
    #[TestWith(['52998224725', '(11) 97777-0009', 'document'])]
    #[TestWith([' 529 982 247 25', '(11) 97777-0009', 'document'])]
    #[TestWith(['A52998224725', '(11) 97777-0009', 'document'])]
    #[TestWith(['ABC52998224725', '(11) 97777-0009', 'document'])]
    #[TestWith(['444.555.666-19', '(11) 98888-7777', 'phone'])]
    #[TestWith(['444.555.666-19', '(11)98888-7777', 'phone'])]
    #[TestWith(['444.555.666-19', '11988887777', 'phone'])]
    public function test_the_same_holder_does_not_register_twice_whatever_the_spelling(string $document, string $phone, string $field): void
    {
        $marina = $this->holder('Marina Costa', '529.982.247-25', '(11) 98888-7777');
        app(OpenAccount::class)->open($marina, self::ADDRESS);

        $this->fillForm()
            ->set('email', 'segunda@example.com')
            ->set('document', $document)
            ->set('phone', $phone)
            ->set('password', 'senha-de-teste')
            ->set('password_confirmation', 'senha-de-teste')
            ->call('register')
            ->assertHasErrors($field);

        $this->assertGuest();
        $this->assertSame([1, 1, 1], [User::query()->count(), Business::query()->count(), Wallet::query()->whereNotNull('opened_at')->count()]);
    }

    #[TestWith(['12345678000195', '12.345.678/0001-95', '12.345.678/0001-95'])]
    #[TestWith(['52998224725', '529.982.247-25', null])]
    public function test_the_document_and_the_phone_are_stored_with_the_mask(string $typed, string $document, ?string $taxId): void
    {
        $this->comesFromGoogle('clara@example.com');
        $this->fillForm()->set('document', $typed)->set('phone', '11977770003')->call('register')->assertHasNoErrors();

        $clara = User::query()->sole();
        $this->assertSame([$document, '(11) 97777-0003', $taxId], [$clara->document, $clara->phone, $clara->business?->tax_id]);
    }

    private function comesFromGoogle(string $email): void
    {
        session()->put('social_user', ['google_id' => 'g-clara', 'name' => 'Clara Mota', 'email' => $email, 'provider' => 'google']);
    }

    private function fillForm(): Testable
    {
        return Livewire::test(Register::class)
            ->set('name', 'Clara Mota')
            ->set('document', '444.555.666-19')
            ->set('phone', '(11) 97777-0003')
            ->set('terms', true);
    }

    private function assertUntouched(User $victim): void
    {
        $this->assertGuest();
        $this->assertEquals($victim->getAttributes(), User::query()->findOrFail($victim->id)->getAttributes());
        $this->assertSame(137950, $this->cents($victim));
    }
}

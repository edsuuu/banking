<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class ConfirmIdentityTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    private const string CONFIRMED_AT = 'auth.password_confirmed_at';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->holder();
        $this->actingAs($this->user);
    }

    public function test_the_sixth_password_in_a_minute_is_refused_even_when_right(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/user/confirm-password', ['password' => 'errada'])->assertSessionHasErrors('password');
        }

        $this->post('/user/confirm-password', ['password' => 'password'])->assertTooManyRequests()->assertSessionMissing(self::CONFIRMED_AT);

        $this->travel(61)->seconds();
        $this->post('/user/confirm-password', ['password' => 'password'])->assertRedirect()->assertSessionHas(self::CONFIRMED_AT);
    }

    public function test_the_sixth_two_factor_code_in_a_minute_is_refused_even_when_right(): void
    {
        $secret = $this->enableTwoFactor();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/user/confirm-sudo-2fa', ['code' => '000000'])->assertSessionHasErrors('code');
        }

        $this->post('/user/confirm-sudo-2fa', ['code' => $this->code($secret)])->assertTooManyRequests()->assertSessionMissing(self::CONFIRMED_AT);

        $this->travel(61)->seconds();
        $this->post('/user/confirm-sudo-2fa', ['code' => $this->code($secret)])->assertRedirect()->assertSessionHas(self::CONFIRMED_AT);
    }

    public function test_password_and_code_share_the_same_five_attempts(): void
    {
        $secret = $this->enableTwoFactor();

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->post('/user/confirm-password', ['password' => 'errada']);
        }

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $this->post('/user/confirm-sudo-2fa', ['code' => '000000'])->assertSessionHasErrors('code');
        }

        $this->post('/user/confirm-sudo-2fa', ['code' => $this->code($secret)])->assertTooManyRequests()->assertSessionMissing(self::CONFIRMED_AT);
        $this->post('/user/confirm-password', ['password' => 'password'])->assertTooManyRequests()->assertSessionMissing(self::CONFIRMED_AT);
    }

    public function test_the_limit_of_one_person_does_not_block_another(): void
    {
        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->post('/user/confirm-password', ['password' => 'errada']);
        }

        $this->actingAs($this->holder('Bruno Dias', '111.222.333-96'))
            ->post('/user/confirm-password', ['password' => 'password'])
            ->assertSessionHas(self::CONFIRMED_AT);
    }

    public function test_who_does_not_get_a_turn_to_count_the_attempt_is_refused_like_the_sixth(): void
    {
        Sleep::fake(syncWithCarbon: true);
        Cache::lock("identity:{$this->user->id}:lock", 60)->get();

        $this->post('/user/confirm-password', ['password' => 'password'])->assertTooManyRequests()->assertSessionMissing(self::CONFIRMED_AT);
    }

    public function test_a_deadlock_while_waiting_for_the_turn_goes_back_to_the_queue(): void
    {
        $lock = Cache::lock("identity:{$this->user->id}:lock", 10);
        Cache::partialMock()->shouldReceive('lock')->twice()->andReturnUsing(
            fn () => throw new RuntimeException('Deadlock found when trying to get lock'),
            fn () => $lock,
        );

        $this->post('/user/confirm-password', ['password' => 'password'])->assertSessionHas(self::CONFIRMED_AT);
    }

    public function test_the_google_account_of_the_user_confirms(): void
    {
        Socialite::fake('google', (new GoogleUser)->map(['id' => 'g-1', 'name' => 'Marina', 'email' => $this->user->email]));

        $this->get('/oauth2/google/callback')->assertRedirect()->assertSessionHas(self::CONFIRMED_AT);
    }

    public function test_another_google_account_does_not_confirm(): void
    {
        Socialite::fake('google', (new GoogleUser)->map(['id' => 'g-2', 'name' => 'Outra', 'email' => 'outra@example.com']));

        $this->get('/oauth2/google/callback')->assertSessionMissing(self::CONFIRMED_AT);
    }

    // Trocar o e-mail sem confirmar nada deixaria qualquer sessão aberta confirmar a identidade com outra conta Google.
    public function test_an_open_session_changes_neither_email_nor_password_by_the_package_routes(): void
    {
        $this->put('/user/profile-information', ['name' => 'Marina Costa', 'email' => 'outra@example.com'])->assertNotFound();
        $this->put('/user/password', ['current_password' => 'errada', 'password' => 'novasenha', 'password_confirmation' => 'novasenha'])->assertNotFound();

        $this->assertSame($this->user->email, $this->user->fresh()?->email);
    }

    private function enableTwoFactor(): string
    {
        app(EnableTwoFactorAuthentication::class)($this->user);
        $this->user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return decrypt((string) $this->user->two_factor_secret);
    }

    private function code(string $secret): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Livewire\GlobalModal;
use App\Livewire\Settings\Security\Password;
use App\Livewire\Settings\Security\TwoFactor;
use App\Models\BusinessWebhook;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

/**
 * Trocar a senha ou o 2FA dá um jeito novo de confirmar a identidade. Quem só tem a sessão aberta não pode fazer isso.
 */
final class SecuritySettingsTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    private const string CONFIRMED_AT = 'auth.password_confirmed_at';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->holderWithAccount('Ana Prado', 100000);
        $this->actingAs($this->user);
    }

    #[DataProvider('settingsComponents')]
    public function test_the_modal_of_an_open_session_does_not_mount_settings(string $component): void
    {
        preg_match('/wire:snapshot="([^"]*global-modal[^"]*)"/', (string) $this->get('/conta')->assertOk()->getContent(), $matches);

        $this->withHeaders(['X-Livewire' => '1'])->postJson(Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES),
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'openModal', 'params' => [$component]]],
        ]]])->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function settingsComponents(): array
    {
        return [
            'senha' => ['settings.security.password'],
            '2FA' => ['settings.security.two-factor'],
            'perfil' => ['settings.profile.index'],
            'modal do pacote, que monta qualquer outro' => ['livewire-ui-modal'],
        ];
    }

    public function test_the_browser_does_not_swap_the_component_of_the_modal(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(GlobalModal::class)->set('component', 'settings.security.password');
    }

    #[DataProvider('modals')]
    public function test_the_modal_still_opens_what_is_a_modal(string $component): void
    {
        $webhook = BusinessWebhook::query()->create(['business_id' => $this->user->business_id, 'url' => 'https://loja.example.com', 'public_key' => 'pk', 'secret_key' => 'sk']);

        Livewire::test(GlobalModal::class)->call('openModal', $component, ['webhookId' => $webhook->id])->assertOk()->assertSet('component', $component);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function modals(): array
    {
        return [
            'categoria' => ['products.category-modal'],
            'excluir webhook' => ['webhooks.delete'],
            'webhook' => ['webhooks.form'],
            'registros do webhook' => ['webhooks.logs'],
            'conta do saque' => ['withdrawals.account-form'],
            'saque' => ['withdrawals.form'],
        ];
    }

    #[DataProvider('oldConfirmations')]
    public function test_without_a_recent_confirmation_the_password_stays(?int $minutesAgo): void
    {
        $this->confirmedMinutesAgo($minutesAgo);

        $this->changePassword()->assertRedirect(route('password.confirm'));

        $this->assertTrue(Hash::check('password', (string) $this->user->fresh()?->password));
    }

    #[DataProvider('oldConfirmations')]
    public function test_without_a_recent_confirmation_two_factor_stays(?int $minutesAgo): void
    {
        $this->confirmedMinutesAgo($minutesAgo);

        $this->refuses('enable');

        app(EnableTwoFactorAuthentication::class)($this->user);
        $code = app(Google2FA::class)->getCurrentOtp(decrypt((string) $this->user->two_factor_secret));
        $this->refuses('confirm', $code);

        $this->user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->refuses('regenerateRecoveryCodes');
        $this->refuses('disable');
    }

    /**
     * @return array<string, array{int|null}>
     */
    public static function oldConfirmations(): array
    {
        return ['nunca confirmou' => [null], 'confirmou há 16 minutos' => [16]];
    }

    public function test_with_a_recent_confirmation_password_and_two_factor_change(): void
    {
        $this->confirmedMinutesAgo(14);

        $this->changePassword()->assertNoRedirect();
        $this->assertTrue(Hash::check('invasor-123', (string) $this->user->fresh()?->password));

        $screen = Livewire::test(TwoFactor::class)->call('enable')->assertHasNoErrors()->assertSeeHtml('<svg');
        $secret = decrypt((string) $this->user->fresh()?->two_factor_secret);
        $screen->set('code', app(Google2FA::class)->getCurrentOtp($secret))->call('confirm')->assertSee('2FA Ativado!');
        $this->assertNotNull($this->user->fresh()?->two_factor_confirmed_at);

        $codes = $this->user->fresh()?->two_factor_recovery_codes;
        $screen->call('regenerateRecoveryCodes');
        $this->assertNotSame($codes, $this->user->fresh()?->two_factor_recovery_codes);

        $screen->call('disable');
        $this->assertNull($this->user->fresh()?->two_factor_secret);
    }

    // O QR guarda o segredo, e com o segredo o código do 2FA confirma a identidade.
    public function test_the_secret_and_the_recovery_codes_do_not_show_without_a_recent_confirmation(): void
    {
        app(EnableTwoFactorAuthentication::class)($this->user);

        Livewire::test(TwoFactor::class)->assertDontSeeHtml('<svg')->assertSee('Ativar Agora');

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(TwoFactor::class)->set('showingRecoveryCodes', true);
    }

    public function test_after_fifteen_minutes_settings_opens_but_the_package_routes_ask_again(): void
    {
        $this->withSession([self::CONFIRMED_AT => time() - 3600])->get('/settings')->assertOk();

        foreach ([['post', '/user/two-factor-authentication'], ['get', '/user/two-factor-secret-key'], ['delete', '/user/two-factor-authentication']] as [$method, $uri]) {
            $this->withSession([self::CONFIRMED_AT => time() - 901])->{$method}($uri)->assertRedirect('/user/confirm-password');
        }

        $this->assertNull($this->user->fresh()?->two_factor_secret);
    }

    private function confirmedMinutesAgo(?int $minutes): void
    {
        session()->put(self::CONFIRMED_AT, is_null($minutes) ? null : now()->subMinutes($minutes)->getTimestamp());
    }

    private function changePassword(): Testable
    {
        return Livewire::test(Password::class)
            ->set('password', 'invasor-123')
            ->set('password_confirmation', 'invasor-123')
            ->call('updatePassword')
            ->assertHasNoErrors();
    }

    private function refuses(string $action, ?string $code = null): void
    {
        $columns = ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'];
        $before = $this->user->refresh()->only($columns);

        Livewire::test(TwoFactor::class)->set('code', $code)->call($action)->assertRedirect(route('password.confirm'));

        $this->assertEquals($before, $this->user->refresh()->only($columns), "A ação {$action} mudou o 2FA.");
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Access\UserRole;
use App\Domain\Fraud\FraudOperation;
use App\Livewire\Settings\Security\Password;
use App\Livewire\Settings\Security\TwoFactor;
use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Fraud\FraudScreening;
use App\Services\Fraud\ScreenedOperation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class SecurityEventsTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = $this->holderWithAccount('Ana Prado');
    }

    public function test_changing_and_resetting_the_password_leaves_only_the_fact(): void
    {
        $this->confirmed();
        Livewire::test(Password::class)->set('password', 'segredo-novo-1')->set('password_confirmation', 'segredo-novo-1')->call('updatePassword')->assertHasNoErrors();
        app(ResetUserPassword::class)->reset($this->ana, ['password' => 'segredo-novo-2', 'password_confirmation' => 'segredo-novo-2']);

        $this->assertEvents(['security.password_changed', 'security.password_reset']);
        $this->assertStringNotContainsString('segredo-novo', AuditEvent::query()->get()->toJson());
    }

    public function test_two_factor_is_recorded_when_it_turns_on_and_off_and_not_when_it_only_confirms_the_identity(): void
    {
        $this->confirmed();
        Livewire::test(TwoFactor::class)->call('enable')->call('close');
        $this->assertEvents([]);

        $this->confirmed();
        $screen = Livewire::test(TwoFactor::class)->call('enable');
        $code = app(Google2FA::class)->getCurrentOtp(decrypt((string) $this->ana->fresh()?->two_factor_secret));
        $screen->set('code', $code)->call('confirm')->assertHasNoErrors();
        $this->assertEvents(['security.two_factor_enabled']);

        cache()->flush();
        $this->travel(1)->minutes();
        $code = app(Google2FA::class)->getCurrentOtp(decrypt((string) $this->ana->fresh()?->two_factor_secret));
        $this->actingAs($this->ana->refresh())->post(route('password.confirm.2fa'), ['code' => $code])->assertRedirect(route('settings.index'));
        $this->assertEvents(['security.two_factor_enabled']);

        $this->confirmed();
        Livewire::test(TwoFactor::class)->call('disable');
        $this->assertEvents(['security.two_factor_enabled', 'security.two_factor_disabled']);
    }

    /**
     * As rotas do Fortify trocam o segredo e os códigos de quem já tem o 2FA ligado, sem passar pela tela.
     */
    public function test_replacing_the_secret_or_the_recovery_codes_leaves_an_event_and_counts_for_the_screening(): void
    {
        $this->travelTo(today()->setTime(14, 0));
        $this->confirmed();
        $this->post(route('two-factor.enable'))->assertRedirect();
        $this->post(route('two-factor.regenerate-recovery-codes'))->assertRedirect();
        $this->assertEvents([]);

        $this->ana->refresh()->forceFill(['two_factor_confirmed_at' => now()->subYear()])->save();
        $secret = $this->ana->two_factor_secret;
        $this->confirmed();
        $this->post(route('two-factor.enable'), ['force' => 1])->assertRedirect();
        $this->assertNotSame($secret, $this->ana->refresh()->two_factor_secret);
        $this->assertEvents(['security.two_factor_replaced']);
        $this->assertSame(['recent_credential_change'], $this->rulesHit());

        $this->travel(25)->hours();
        $this->assertSame([], $this->rulesHit());
        $this->confirmed();
        $this->post(route('two-factor.regenerate-recovery-codes'))->assertRedirect();
        $this->assertEvents(['security.two_factor_replaced', 'security.recovery_codes_replaced']);
        $this->assertSame(['recent_credential_change'], $this->rulesHit());
    }

    public function test_only_the_login_of_an_operator_is_recorded(): void
    {
        auth()->login($this->ana);
        $this->assertEvents([]);

        $this->ana->forceFill(['role' => UserRole::Operator])->save();
        auth()->login($this->ana);

        $this->assertEvents(['auth.operator_login'], 'operator');
    }

    /**
     * @return list<string>
     */
    private function rulesHit(): array
    {
        config(['fraud.screening' => true, 'fraud.hold_at' => 0]);
        $operation = new ScreenedOperation($this->walletOf($this->ana), FraudOperation::Transfer, 'pedido', 100, []);

        return array_keys(app(FraudScreening::class)->suspicion($operation)->hits ?? []);
    }

    private function confirmed(): void
    {
        $this->actingAs($this->ana->refresh());
        session(['auth.password_confirmed_at' => now()->getTimestamp()]);
    }

    /**
     * @param  list<string>  $events
     */
    private function assertEvents(array $events, string $role = 'customer'): void
    {
        $recorded = AuditEvent::query()->oldest('id')->get();

        $this->assertSame($events, $recorded->pluck('event')->all());

        foreach ($recorded as $event) {
            $this->assertSame([$this->ana->id, $role, 'user', $this->ana->id], [$event->actor_id, $event->actor_role, $event->subject_type, $event->subject_id]);
        }
    }
}

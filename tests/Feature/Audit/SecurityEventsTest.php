<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Access\UserRole;
use App\Livewire\Settings\Security\Password;
use App\Livewire\Settings\Security\TwoFactor;
use App\Models\AuditEvent;
use App\Models\User;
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

    public function test_only_the_login_of_an_operator_is_recorded(): void
    {
        auth()->login($this->ana);
        $this->assertEvents([]);

        $this->ana->forceFill(['role' => UserRole::Operator])->save();
        auth()->login($this->ana);

        $this->assertEvents(['auth.operator_login'], 'operator');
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

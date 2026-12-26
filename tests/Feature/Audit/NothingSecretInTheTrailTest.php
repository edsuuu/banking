<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Audit\AuditAction;
use App\Livewire\Cards\Index;
use App\Livewire\Operator\Accounts\Show;
use App\Livewire\Settings\Security\Password;
use App\Livewire\Settings\Security\TwoFactor;
use App\Models\AccountBlock;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\ReadsLogs;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class NothingSecretInTheTrailTest extends TestCase
{
    use ReadsLogs;
    use RefreshDatabase;
    use WithHolders;

    private const string LONG_NUMBER = '/(?<!\d)(?:\d[ -]?){12,18}\d(?!\d)/';

    /**
     * Passa por toda ação que grava na trilha, e o operador ainda cola documento e cartão no motivo.
     */
    public function test_after_a_whole_journey_there_is_no_secret_in_the_trail_nor_in_the_log(): void
    {
        $this->captureLogs();
        $marina = $this->holderWithAccount('Marina Costa', 50000);
        $olga = $this->holder('Olga Ferraz');
        $secrets = [$marina->document, preg_replace('/\D/', '', $marina->document), $olga->document, 'segredo-novo-1', 'segredo-novo-2', '4111 1111 1111 1111', '4111-1111-1111-1111', '52998224725'];

        $this->confirmed($olga);
        Livewire::test(Password::class)->set('password', 'segredo-novo-1')->set('password_confirmation', 'segredo-novo-1')->call('updatePassword')->assertHasNoErrors();
        app(ResetUserPassword::class)->reset($olga, ['password' => 'segredo-novo-2', 'password_confirmation' => 'segredo-novo-2']);

        $this->confirmed($olga);
        $screen = Livewire::test(TwoFactor::class)->call('enable');
        $twoFactor = decrypt((string) $olga->refresh()->two_factor_secret);
        $code = app(Google2FA::class)->getCurrentOtp($twoFactor);
        $screen->set('code', $code)->call('confirm')->assertHasNoErrors();
        $olga->refresh();
        $secrets = [...$secrets, $twoFactor, $olga->two_factor_secret, ...$olga->recoveryCodes(), $olga->password];
        $this->confirmed($olga);
        Livewire::test(TwoFactor::class)->call('disable');

        $this->artisan('bank:operator', ['email' => $olga->email])->assertSuccessful();
        auth()->logout();
        $this->post(route('login'), ['email' => $olga->email, 'password' => 'segredo-novo-2'])->assertRedirect();
        $this->assertAuthenticatedAs($olga);
        $secrets[] = (string) $olga->refresh()->remember_token;
        $secrets[] = session()->getId();

        $this->confirmed($olga);
        $screen = Livewire::test(Show::class, ['wallet' => $this->walletOf($marina)->id])
            ->set('note', "Titular {$marina->document}, cartão 4111 1111 1111 1111 e 4111-1111-1111-1111")->call('block')->assertHasNoErrors();
        $block = AccountBlock::query()->sole();
        $screen->set("releaseNotes.{$block->id}", 'Conferido com o documento 52998224725')->call('releaseBlock', $block->id)->assertHasNoErrors();
        $this->artisan('bank:operator', ['email' => $olga->email, '--revoke' => true])->assertSuccessful();

        $this->confirmed($marina);
        Livewire::test(Index::class)->call('order')
            ->set('merchant', 'Loja 4111 1111 1111 1111')->set('amount', '10,00')->call('authorizePurchase')->assertHasErrors('merchant')
            ->set('merchant', 'Mercado')->call('authorizePurchase')->assertHasNoErrors()
            ->call('block')->call('unblock')->assertHasNoErrors();

        $events = AuditEvent::query()->oldest('id')->get();
        $this->assertEqualsCanonicalizing(array_column(AuditAction::cases(), 'value'), $events->pluck('event')->unique()->all(), 'Ação nova na trilha entra nesta jornada.');

        $trail = json_encode($events->map(fn (AuditEvent $event): array => $event->getAttributes())->all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('[número removido]', $trail);
        $this->assertHasNoSecret($trail, array_filter($secrets));

        foreach (['audit', 'operator', 'banking', 'cards'] as $channel) {
            $this->assertHasNoSecret(json_encode($this->logged($channel), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), array_filter($secrets));
        }
    }

    /**
     * Prova que a conferência acusa: sem isto, uma expressão errada passaria sempre.
     */
    #[DataProvider('longNumbers')]
    public function test_the_sweep_would_catch_a_long_number(string $text): void
    {
        $this->assertMatchesRegularExpression(self::LONG_NUMBER, $text);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function longNumbers(): array
    {
        return ['13' => ['a 1234567890123 b'], '16 com espaço' => ['4111 1111 1111 1111'], '19' => ['1234567890123456789']];
    }

    /**
     * Os hashes e o request_id são hexadecimais: por acaso podem ter muitos algarismos seguidos.
     *
     * @param  array<int, string>  $secrets
     */
    private function assertHasNoSecret(string $text, array $secrets): void
    {
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }

        $written = (string) preg_replace('/"(hash|previous_hash|request_id|run_id|occurred_at|datetime)":"[^"]*"/', '', $text);
        $this->assertDoesNotMatchRegularExpression(self::LONG_NUMBER, $written);
    }

    private function confirmed(User $user): void
    {
        $this->actingAs($user->refresh());
        session(['auth.password_confirmed_at' => now()->getTimestamp()]);
    }
}

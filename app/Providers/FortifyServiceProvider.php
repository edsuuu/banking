<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        Fortify::loginView(function () {
            return view('banking.auth.login');
        });

        Fortify::registerView(function () {
            return view('banking.auth.register');
        });

        Fortify::confirmPasswordView(function () {
            return view('banking.auth.confirm-password');
        });

        Fortify::twoFactorChallengeView(function () {
            return view('banking.auth.two-factor-challenge');
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // Conta antes de comparar e dentro de uma trava. Limit::perMinute compara antes de contar, e o hit()
        // sozinho regrava o contador com 1 quando dois pedidos o criam juntos: nos dois casos passa tentativa a mais.
        // Quem não consegue a vez em 5 segundos é recusado sem tentar. No MySQL, a trava do Laravel às vezes acusa impasse
        // em vez de esperar: ainda não era a vez, então entra na fila de novo.
        RateLimiter::for('identity', function (Request $request) {
            $key = "identity:{$request->user()?->id}";

            try {
                $attempts = retry(
                    3,
                    fn (): int => Cache::lock("{$key}:lock", 10)->block(5, fn (): int => RateLimiter::hit($key)),
                    when: app(ConcurrencyErrorDetector::class)->causedByConcurrencyError(...),
                );
            } catch (LockTimeoutException $exception) {
                Log::channel('banking')->warning('[WARN] confirmação de identidade recusada por excesso de pedidos juntos', [
                    'user_id' => $request->user()?->id,
                    'exception' => $exception,
                ]);
                abort(429);
            }

            abort_if($attempts > config('banking.security.confirmation_attempts_per_minute'), 429);

            return Limit::none();
        });
    }
}

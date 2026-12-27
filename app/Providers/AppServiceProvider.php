<?php

namespace App\Providers;

use Illuminate\Auth\Events\Authenticated;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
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
        Vite::usePreloadTagAttributes(false);

        Event::listen(fn (Authenticated $event) => Context::add('user_id', $event->user->getAuthIdentifier()));
        Event::listen(fn (CommandStarting $event) => Context::add('run_id', (string) Str::uuid7()));
    }
}

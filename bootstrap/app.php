<?php

use App\Http\Controllers\HealthController;
use App\Http\Middleware\AssignRequestId;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Fora do grupo web: a sessão mora no banco de dados, e com ele caído a resposta seria a página de erro.
        then: fn () => Route::get('/saude', HealthController::class)->middleware(AssignRequestId::class)->name('health'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [
            AssignRequestId::class,
        ], append: [
            \App\Http\Middleware\CheckTwoFactorTimeout::class,
        ]);
        $middleware->redirectUsersTo('/conta');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

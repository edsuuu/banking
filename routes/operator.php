<?php

declare(strict_types=1);

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::prefix('operador')->name('operator.')->group(function (): void {
    Route::view('/', 'banking.operator.dashboard')->name('dashboard');
    Route::view('/contas', 'banking.operator.accounts.index')->name('accounts.index');
    // Decidir pede confirmação recente. Pedir já na entrada evita perder o que foi escrito no formulário.
    Route::middleware(RequirePassword::using(null, config('banking.security.confirmation_minutes') * 60))->group(function (): void {
        Route::view('/contas/{wallet}', 'banking.operator.accounts.show')->where('wallet', '[0-9]{1,18}')->name('accounts.show');
        Route::view('/analises', 'banking.operator.reviews')->name('reviews.index');
        Route::view('/contestacoes', 'banking.operator.contestations.index')->name('contestations.index');
        Route::view('/contestacoes/cartao', 'banking.operator.contestations.cards')->name('contestations.cards');
    });
    Route::view('/auditoria', 'banking.operator.audit')->name('audit');
    Route::view('/saude', 'banking.operator.health')->name('health');
});

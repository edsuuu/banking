<?php

declare(strict_types=1);

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::prefix('operador')->name('operator.')->group(function (): void {
    Route::view('/', 'banking.operator.dashboard')->name('dashboard');
    Route::view('/contas', 'banking.operator.accounts.index')->name('accounts.index');
    // Decidir pede confirmação recente. Pedir já na entrada evita perder o que foi escrito no formulário.
    Route::view('/contas/{wallet}', 'banking.operator.accounts.show')
        ->where('wallet', '[0-9]{1,18}')
        ->middleware(RequirePassword::using(null, config('banking.security.confirmation_minutes') * 60))
        ->name('accounts.show');
    Route::view('/auditoria', 'banking.operator.audit')->name('audit');
});

<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FileController;
use App\Http\Middleware\EnsureAccountIsOpen;
use App\Http\Middleware\EnsureOperator;
use Illuminate\Auth\Middleware\RequirePassword;

Route::view('/', 'banking.welcome')->name('welcome');

if (app()->isLocal()) {
    Route::view('/design-system', 'banking.design-system')->name('design-system');
}

Route::middleware(['guest'])->group(function () {
    Route::view('/login', 'banking.auth.login')->name('login');
    Route::view('/register', 'banking.auth.register')->name('register');
});

// Google Auth (Accessible to both Guests and Authenticated users for Sudo Mode)
Route::get('oauth2/google/redirect', [AuthController::class, 'googleRedirect'])->name('google.redirect');
Route::get('oauth2/google/callback', [AuthController::class, 'googleCallback'])->name('google.callback');
Route::post('/user/confirm-sudo-2fa', [AuthController::class, 'confirmSudo2FA'])->middleware(['auth', 'throttle:identity'])->name('password.confirm.2fa');


Route::middleware(['auth'])->group(function () {
    Route::view('/dashboard', 'banking.dashboard.index')->name('dashboard');
    Route::view('/webhooks', 'banking.webhooks.index')->name('webhooks.index');
    Route::view('/integrations', 'banking.integrations.index')->name('integrations.index');
    Route::view('/settings', 'banking.settings.index')
        ->middleware(RequirePassword::using(null, config('banking.security.settings_page_minutes') * 60))
        ->name('settings.index');
    Route::view('/links', 'banking.links.index')->name('links.index');
    Route::view('/invoices', 'banking.invoices.index')->name('invoices.index');
    Route::view('/customers', 'banking.customers.index')->name('customers.index');
    Route::view('/coupons', 'banking.coupons.index')->name('coupons.index');
    Route::prefix('produtos')->name('products.')->group(function () {
        Route::view('/', 'banking.products.index')->name('index');
        Route::view('/novo', 'banking.products.create')->name('create');
        Route::view('/{product}/editar', 'banking.products.edit')->name('edit');
    });
    Route::get('/files/{uuid}', [FileController::class, 'show'])->name('files.show');
});

Route::middleware(['auth', EnsureAccountIsOpen::class])->group(function () {
    foreach (glob(__DIR__.'/bank/*.php') as $file) {
        require $file;
    }
});

Route::middleware(['auth', EnsureOperator::class])->group(__DIR__.'/operator.php');

Route::post('logout', [AuthController::class, 'logout'])->name('logout');

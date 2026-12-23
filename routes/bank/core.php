<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureAccountIsOpen;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::view('/conta/abrir', 'banking.account.open')->withoutMiddleware(EnsureAccountIsOpen::class)->name('account.open');
Route::view('/conta', 'banking.account.index')->name('account.index');
Route::view('/extrato', 'banking.statement.index')->name('statement.index');
Route::view('/comprovante/{transaction}', 'banking.receipt.show')->where('transaction', '[0-9]{1,18}')->name('receipt.show');
Route::view('/parametros', 'banking.parameters.index')->name('parameters.index');
Route::view('/withdrawals', 'banking.withdrawals.index')->name('withdrawals.index');
Route::view('/transferir', 'banking.transfer.index')
    ->middleware(RequirePassword::using(null, config('banking.security.confirmation_minutes') * 60))
    ->name('transfer.index');

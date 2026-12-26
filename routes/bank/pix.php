<?php

declare(strict_types=1);

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::prefix('/pix')->name('pix.')->group(function (): void {
    Route::view('/receber', 'banking.pix.receive')->name('receive');
    Route::view('/chaves', 'banking.pix.keys')->name('keys');
    Route::view('/limites', 'banking.pix.limits')->name('limits');

    Route::middleware(RequirePassword::using(null, config('banking.security.confirmation_minutes') * 60))->group(function (): void {
        Route::view('/', 'banking.pix.index')->name('index');
        Route::view('/contestar/{payment}', 'banking.pix.contest')->where('payment', '[0-9]{1,18}')->name('contest');
        Route::view('/devolver/{payment}', 'banking.pix.refund')->where('payment', '[0-9]{1,18}')->name('refund');
    });
});

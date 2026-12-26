<?php

declare(strict_types=1);

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::view('/emprestimos', 'banking.loans.index')->name('loans.index');
Route::view('/emprestimos/contratar', 'banking.loans.contract')
    ->middleware(RequirePassword::using(null, config('banking.security.confirmation_minutes') * 60))
    ->name('loans.contract');
Route::view('/emprestimos/{loan}', 'banking.loans.show')->where('loan', '[0-9]{1,18}')->name('loans.show');

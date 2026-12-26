<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('/dividas', 'banking.debts.index')->name('debts.index');
Route::view('/dividas/{loan}/proposta', 'banking.debts.propose')->where('loan', '[0-9]{1,18}')->name('debts.propose');
Route::view('/dividas/acordos/{agreement}', 'banking.debts.show')->where('agreement', '[0-9]{1,18}')->name('debts.show');

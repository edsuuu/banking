<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('/consorcio', 'banking.consortium.index')->name('consortium.index');
Route::view('/consorcio/grupos/{group}', 'banking.consortium.group')->where('group', '[0-9]{1,18}')->name('consortium.group');
Route::view('/consorcio/grupos/{group}/assembleias/{number}', 'banking.consortium.assembly')
    ->where(['group' => '[0-9]{1,18}', 'number' => '[0-9]{1,5}'])
    ->name('consortium.assembly');
Route::view('/consorcio/cotas/{quota}', 'banking.consortium.quota')->where('quota', '[0-9]{1,18}')->name('consortium.quota');

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('/cartao', 'banking.cards.index')->name('cards.index');
Route::view('/cartao/faturas/{invoice}', 'banking.cards.invoice')->where('invoice', '[0-9]{1,18}')->name('cards.invoice');
Route::view('/cartao/compras/{purchase}/contestar', 'banking.cards.dispute')->where('purchase', '[0-9]{1,18}')->name('cards.dispute');

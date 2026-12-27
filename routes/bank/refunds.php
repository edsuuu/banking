<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('/reembolsos', 'banking.refunds.index')->name('refunds.index');

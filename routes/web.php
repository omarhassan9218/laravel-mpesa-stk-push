<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MpesaController;

Route::inertia('/', 'mpesa-pay')->name('home');



Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

Route::post('/mpesa/stk-push', [
    MpesaController::class,
    'stkPush'
]);

Route::post('/mpesa/callback', [
    MpesaController::class,
    'callback'
]);


require __DIR__ . '/settings.php';

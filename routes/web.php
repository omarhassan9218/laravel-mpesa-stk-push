<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MpesaController;

Route::inertia('/', 'mpesa-pay')->name('home');



Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::get('/payments-transactions', [MpesaController::class, 'transactions'])->name('payments.transactions');
    Route::post('/payments-transactions/{transaction}/recheck', [MpesaController::class, 'recheckTransaction'])->name('payments.recheck');
});

Route::post('/mpesa/stk-push', [
    MpesaController::class,
    'stkPush',
])->middleware('throttle:10,1');

Route::get('/mpesa/status/{id}', [
    MpesaController::class,
    'status',
]);

Route::post('/mpesa/callback', [
    MpesaController::class,
    'callback'
]);


require __DIR__ . '/settings.php';

<?php

use App\Http\Controllers\Authority\Admin\Businesses\Subscriptions\Payments\PaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('payments')->name('payments.')->group(function () {
    Route::get('/', [PaymentController::class, 'index'])->middleware('authority.access:businesses,subscriptions,payments')->name('index');
    Route::get('{payment}', [PaymentController::class, 'show'])->whereNumber('payment')->middleware('authority.access:businesses,subscriptions,payments')->name('show');
    Route::get('{payment}/proof', [PaymentController::class, 'proof'])->whereNumber('payment')->middleware('authority.access:businesses,subscriptions,payments')->name('proof');
    Route::post('/', [PaymentController::class, 'store'])->middleware(['authority.access:businesses,subscriptions,payments,create', 'authority.extra:subscription.payment.manage'])->name('store');
    foreach (['approve', 'reject', 'verify'] as $action) {
        Route::post('{payment}/'.$action, [PaymentController::class, $action])->whereNumber('payment')
            ->middleware(['authority.access:businesses,subscriptions,payments,update', 'authority.extra:subscription.payment.manage'])->name($action);
    }
});

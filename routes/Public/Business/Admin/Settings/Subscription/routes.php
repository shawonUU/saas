<?php

use App\Http\Controllers\Public\Business\Admin\Settings\Subscription\SubscriptionController;
use Illuminate\Support\Facades\Route;

Route::prefix('subscription')->name('subscription.')->group(function () {
    Route::get('/', [SubscriptionController::class, 'index'])->name('index');
    Route::post('checkout', [SubscriptionController::class, 'checkout'])->name('checkout');
    Route::get('payments/{payment}', [SubscriptionController::class, 'show'])->whereNumber('payment')->name('show');
    Route::post('payments/{payment}/gateway', [SubscriptionController::class, 'gateway'])->whereNumber('payment')->name('gateway');
    Route::get('payments/{payment}/proof', [SubscriptionController::class, 'proof'])->whereNumber('payment')->name('proof');
});

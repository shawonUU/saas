<?php

use App\Http\Controllers\Authority\Admin\Businesses\Subscriptions\PaymentMethods\PaymentMethodController;
use Illuminate\Support\Facades\Route;

Route::prefix('payment-methods')->name('payment-methods.')->middleware('authority.extra:subscription.payment-method.manage')->group(function () {
    Route::get('/', [PaymentMethodController::class, 'index'])->middleware('authority.access:businesses,subscriptions,payment-methods')->name('index');
    Route::get('create', [PaymentMethodController::class, 'create'])->middleware('authority.access:businesses,subscriptions,payment-methods,create')->name('create');
    Route::post('/', [PaymentMethodController::class, 'store'])->middleware('authority.access:businesses,subscriptions,payment-methods,create')->name('store');
    Route::get('{record}/edit', [PaymentMethodController::class, 'edit'])->whereNumber('record')->middleware('authority.access:businesses,subscriptions,payment-methods,update')->name('edit');
    Route::put('{record}', [PaymentMethodController::class, 'update'])->whereNumber('record')->middleware('authority.access:businesses,subscriptions,payment-methods,update')->name('update');
});

<?php
use Illuminate\Support\Facades\Route;

Route::get('orders',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'index'])->name('orders.index');
Route::get('orders/create',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'create'])->name('orders.create');
Route::post('orders',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'store'])->name('orders.store');
Route::get('orders/details/{order?}',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'show'])->whereNumber('order')->name('orders.show');
Route::post('orders/{order}/cancel',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'cancel'])->whereNumber('order')->name('orders.cancel');

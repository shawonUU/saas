<?php
use Illuminate\Support\Facades\Route;

Route::get('orders',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'index'])->name('orders.index');
Route::get('orders/create',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'create'])->name('orders.create');
Route::post('orders',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'store'])->name('orders.store');
Route::get('orders/details/{order?}',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'show'])->whereNumber('order')->name('orders.show');
Route::post('orders/{order}/send-kot',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'sendKot'])->whereNumber('order')->name('orders.send-kot');
Route::post('orders/{order}/ready-delivery',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'readyDelivery'])->whereNumber('order')->name('orders.ready-delivery');
Route::get('orders/{order}/kot',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'kot'])->whereNumber('order')->name('orders.kot');
Route::get('orders/{order}/print/{document}',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderPrintController::class,'show'])->whereNumber('order')->where('document','invoice|challan|bill')->name('orders.print');
Route::post('orders/{order}/cancel',[\App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController::class,'cancel'])->whereNumber('order')->name('orders.cancel');

<?php

use App\Http\Controllers\Public\Business\Admin\Sales\CreateOrder\CreateOrderController;
use Illuminate\Support\Facades\Route;

Route::get('create-order', [CreateOrderController::class, 'create'])->name('create-order.index');
Route::post('create-order', [CreateOrderController::class, 'store'])->name('create-order.store');

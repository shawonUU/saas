<?php

use App\Http\Controllers\Public\Business\Admin\Sales\OnlineOrders\OnlineOrdersController;
use Illuminate\Support\Facades\Route;

Route::get('online-orders', [OnlineOrdersController::class, 'index'])->name('online-orders.index');

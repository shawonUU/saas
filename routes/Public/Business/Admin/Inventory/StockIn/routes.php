<?php

use App\Http\Controllers\Public\Business\Admin\Inventory\StockIn\StockInController;
use Illuminate\Support\Facades\Route;

Route::get('stock-in', [StockInController::class, 'index'])->name('stock-in.index');
Route::post('stock-in', [StockInController::class, 'store'])->name('stock-in.store');

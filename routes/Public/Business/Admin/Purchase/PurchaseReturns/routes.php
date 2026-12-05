<?php
use Illuminate\Support\Facades\Route;

Route::get('purchase-returns',[\App\Http\Controllers\Public\Business\Admin\Purchase\PurchaseReturns\PurchaseReturnController::class,'index'])->name('purchase-returns.index');
Route::post('purchase-returns',[\App\Http\Controllers\Public\Business\Admin\Purchase\PurchaseReturns\PurchaseReturnController::class,'store'])->name('purchase-returns.store');

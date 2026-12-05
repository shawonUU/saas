<?php
use Illuminate\Support\Facades\Route;

Route::get('receiving',[\App\Http\Controllers\Public\Business\Admin\Purchase\Receiving\PurchaseController::class,'index'])->name('receiving.index');
Route::get('receiving/create',[\App\Http\Controllers\Public\Business\Admin\Purchase\Receiving\PurchaseController::class,'create'])->name('receiving.create');
Route::post('receiving',[\App\Http\Controllers\Public\Business\Admin\Purchase\Receiving\PurchaseController::class,'store'])->name('receiving.store');

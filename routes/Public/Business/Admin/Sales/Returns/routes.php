<?php
use Illuminate\Support\Facades\Route;

Route::post('returns/refund',[\App\Http\Controllers\Public\Business\Admin\Sales\Returns\RefundController::class,'refund'])->name('returns.refund');
Route::get('returns',[\App\Http\Controllers\Public\Business\Admin\Sales\Returns\ReturnController::class,'index'])->name('returns.index');
Route::get('returns/create',[\App\Http\Controllers\Public\Business\Admin\Sales\Returns\ReturnController::class,'create'])->name('returns.create');
Route::post('returns',[\App\Http\Controllers\Public\Business\Admin\Sales\Returns\ReturnController::class,'store'])->name('returns.store');

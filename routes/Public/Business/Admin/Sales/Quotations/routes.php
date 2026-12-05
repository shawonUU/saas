<?php
use Illuminate\Support\Facades\Route;

Route::get('quotations',[\App\Http\Controllers\Public\Business\Admin\Sales\Quotations\QuotationController::class,'index'])->name('quotations.index');
Route::post('quotations/{record}/convert',[\App\Http\Controllers\Public\Business\Admin\Sales\Quotations\QuotationController::class,'convert'])->whereNumber('record')->name('quotations.convert');
Route::get('quotations/create',[\App\Http\Controllers\Public\Business\Admin\Sales\Quotations\QuotationController::class,'create'])->name('quotations.create');
Route::post('quotations',[\App\Http\Controllers\Public\Business\Admin\Sales\Quotations\QuotationController::class,'store'])->name('quotations.store');

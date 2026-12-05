<?php

use App\Http\Controllers\Public\Business\Admin\Settings\Business\BusinessDate\BusinessDateController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Public\Business\Admin\Settings\Business\BusinessDate\BranchDayController;

Route::get('business/business-date', [BusinessDateController::class, 'index'])->name('business.business-date.index');
Route::put('business/business-date', [BusinessDateController::class, 'update'])->name('business.business-date.update');
Route::post('business/business-date/close', [BusinessDateController::class, 'close'])->name('business.business-date.close');

Route::get('business/business-date/branch',[BranchDayController::class,'index'])->name('business.business-date.branch.index');
Route::put('business/business-date/branch',[BranchDayController::class,'update'])->name('business.business-date.branch.update');
Route::post('business/business-date/branch/close',[BranchDayController::class,'close'])->name('business.business-date.branch.close');

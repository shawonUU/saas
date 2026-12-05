<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Public\Business\Admin\Configurations\Branch\BranchController;
Route::get('branch',[BranchController::class,'index'])->name('branch.index');
Route::post('branch',[BranchController::class,'store'])->name('branch.store');
Route::put('branch/{record}',[BranchController::class,'update'])->whereNumber('record')->name('branch.update');

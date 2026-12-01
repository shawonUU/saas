<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\Businesses\Categories\CategoryController;
Route::get('categories',[CategoryController::class,'index'])->middleware('authority.access:businesses,categories')->name('categories.index');
Route::post('categories',[CategoryController::class,'store'])->middleware('authority.access:businesses,categories,-,create')->name('categories.store');
Route::put('categories/{record}',[CategoryController::class,'update'])->middleware('authority.access:businesses,categories,-,update')->name('categories.update');
Route::delete('categories/{record}',[CategoryController::class,'destroy'])->middleware('authority.access:businesses,categories,-,delete')->name('categories.destroy');

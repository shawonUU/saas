<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\Businesses\Directory\BusinessController;
Route::get('directory',[BusinessController::class,'index'])->middleware('authority.access:businesses,directory')->name('directory.index');
Route::put('directory/{record}',[BusinessController::class,'update'])->middleware('authority.access:businesses,directory,-,update')->name('directory.update');

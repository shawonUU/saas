<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\Authorization\AccessControl\AccessControlController;
Route::get('access-control',[AccessControlController::class,'index'])->middleware('authority.access:authorization,access-control')->name('access-control.index');
Route::get('access-control/{record}',[AccessControlController::class,'show'])->middleware('authority.access:authorization,access-control')->name('access-control.show');
Route::put('access-control/{record}',[AccessControlController::class,'update'])->middleware(['authority.access:authorization,access-control,-,update','authority.extra:authority.access.manage'])->name('access-control.update');

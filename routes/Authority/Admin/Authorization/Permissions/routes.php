<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Authorization\Permissions\PermissionController;
Route::get('permissions', [PermissionController::class,'index'])->middleware('authority.access:business-navigation,permissions')->name('permissions.index');
Route::post('permissions', [PermissionController::class,'store'])->middleware('authority.access:business-navigation,permissions,-,create')->name('permissions.store');
Route::put('permissions/{record}', [PermissionController::class,'update'])->whereNumber('record')->middleware('authority.access:business-navigation,permissions,-,update')->name('permissions.update');
Route::delete('permissions/{record}', [PermissionController::class,'destroy'])->whereNumber('record')->middleware('authority.access:business-navigation,permissions,-,delete')->name('permissions.destroy');

<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\Authorization\Roles\RoleController;
Route::get('roles',[RoleController::class,'index'])->middleware('authority.access:authorization,roles')->name('roles.index');
Route::post('roles',[RoleController::class,'store'])->middleware(['authority.access:authorization,roles,-,create','authority.extra:authority.access.manage'])->name('roles.store');
Route::put('roles/{record}',[RoleController::class,'update'])->middleware(['authority.access:authorization,roles,-,update','authority.extra:authority.access.manage'])->name('roles.update');
Route::delete('roles/{record}',[RoleController::class,'destroy'])->middleware(['authority.access:authorization,roles,-,delete','authority.extra:authority.access.manage'])->name('roles.destroy');
Route::get('roles/{record}/access',[RoleController::class,'access'])->middleware('authority.access:authorization,roles')->name('roles.access');
Route::put('roles/{record}/access',[RoleController::class,'saveAccess'])->middleware(['authority.access:authorization,roles,-,update','authority.extra:authority.access.manage'])->name('roles.access.save');

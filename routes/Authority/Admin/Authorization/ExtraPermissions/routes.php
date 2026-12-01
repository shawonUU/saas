<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\Authorization\ExtraPermissions\ExtraPermissionController;
Route::get('extra-permissions',[ExtraPermissionController::class,'index'])->middleware('authority.access:authorization,extra-permissions')->name('extra-permissions.index');
Route::post('extra-permissions',[ExtraPermissionController::class,'store'])->middleware(['authority.access:authorization,extra-permissions,-,create','authority.extra:authority.access.manage'])->name('extra-permissions.store');
Route::put('extra-permissions/{record}',[ExtraPermissionController::class,'update'])->middleware(['authority.access:authorization,extra-permissions,-,update','authority.extra:authority.access.manage'])->name('extra-permissions.update');
Route::delete('extra-permissions/{record}',[ExtraPermissionController::class,'destroy'])->middleware(['authority.access:authorization,extra-permissions,-,delete','authority.extra:authority.access.manage'])->name('extra-permissions.destroy');

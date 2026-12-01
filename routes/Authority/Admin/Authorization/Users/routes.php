<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\Authorization\Users\UserController;
Route::get('users',[UserController::class,'index'])->middleware('authority.access:authorization,users')->name('users.index');
Route::post('users',[UserController::class,'store'])->middleware(['authority.access:authorization,users,-,create','authority.extra:authority.user.manage'])->name('users.store');
Route::put('users/{record}',[UserController::class,'update'])->middleware(['authority.access:authorization,users,-,update','authority.extra:authority.user.manage'])->name('users.update');
Route::delete('users/{record}',[UserController::class,'destroy'])->middleware(['authority.access:authorization,users,-,delete','authority.extra:authority.user.manage'])->name('users.destroy');

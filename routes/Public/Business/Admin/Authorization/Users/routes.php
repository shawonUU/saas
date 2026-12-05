<?php
use Illuminate\Support\Facades\Route;

Route::get('users',[\App\Http\Controllers\Public\Business\Admin\Authorization\Users\BusinessUserController::class,'index'])->name('users.index');
Route::post('users',[\App\Http\Controllers\Public\Business\Admin\Authorization\Users\BusinessUserController::class,'store'])->name('users.store');
Route::put('users/{memberId}',[\App\Http\Controllers\Public\Business\Admin\Authorization\Users\BusinessUserController::class,'update'])->name('users.update');

Route::put('users/{member}/branch-access',[\App\Http\Controllers\Public\Business\Admin\Configurations\Branch\BranchController::class,'assign'])->whereNumber('member')->name('users.branch-access.update');

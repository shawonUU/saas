<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\NavigationManagement\Menus\MenuController;
Route::get('menus',[MenuController::class,'index'])->middleware('authority.access:platform-settings,navigation,menus')->name('menus.index');
Route::post('menus',[MenuController::class,'store'])->middleware('authority.access:platform-settings,navigation,menus,create')->name('menus.store');
Route::put('menus/{record}',[MenuController::class,'update'])->middleware('authority.access:platform-settings,navigation,menus,update')->name('menus.update');
Route::delete('menus/{record}',[MenuController::class,'destroy'])->middleware('authority.access:platform-settings,navigation,menus,delete')->name('menus.destroy');

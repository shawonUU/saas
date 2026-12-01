<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\NavigationManagement\ChildMenus\ChildMenuController;
Route::get('child-menus',[ChildMenuController::class,'index'])->middleware('authority.access:platform-settings,navigation,child-menus')->name('child-menus.index');
Route::post('child-menus',[ChildMenuController::class,'store'])->middleware('authority.access:platform-settings,navigation,child-menus,create')->name('child-menus.store');
Route::put('child-menus/{record}',[ChildMenuController::class,'update'])->middleware('authority.access:platform-settings,navigation,child-menus,update')->name('child-menus.update');
Route::delete('child-menus/{record}',[ChildMenuController::class,'destroy'])->middleware('authority.access:platform-settings,navigation,child-menus,delete')->name('child-menus.destroy');

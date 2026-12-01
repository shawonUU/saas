<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\NavigationManagement\Modules\ModuleController;
Route::get('modules',[ModuleController::class,'index'])->middleware('authority.access:platform-settings,navigation,modules')->name('modules.index');
Route::post('modules',[ModuleController::class,'store'])->middleware('authority.access:platform-settings,navigation,modules,create')->name('modules.store');
Route::put('modules/{record}',[ModuleController::class,'update'])->middleware('authority.access:platform-settings,navigation,modules,update')->name('modules.update');
Route::delete('modules/{record}',[ModuleController::class,'destroy'])->middleware('authority.access:platform-settings,navigation,modules,delete')->name('modules.destroy');

<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications\Dashboard\DashboardController;
Route::get('dashboard',[DashboardController::class,'index'])->middleware('authority.access:platform-settings,notifications,dashboard')->name('dashboard.index');

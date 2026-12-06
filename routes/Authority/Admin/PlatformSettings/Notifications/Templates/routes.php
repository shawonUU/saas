<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications\Templates\TemplatesController;
Route::get('templates',[TemplatesController::class,'index'])->middleware('authority.access:platform-settings,notifications,templates')->name('templates.index');
Route::post('templates',[TemplatesController::class,'save'])->middleware(['authority.access:platform-settings,notifications,templates,update','throttle:20,1'])->name('templates.save');

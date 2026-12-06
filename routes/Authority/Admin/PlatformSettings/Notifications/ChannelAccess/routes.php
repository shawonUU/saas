<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications\ChannelAccess\ChannelAccessController;
Route::get('channel-access',[ChannelAccessController::class,'index'])->middleware('authority.access:platform-settings,notifications,channel-access')->name('channel-access.index');
Route::post('channel-access/{business}',[ChannelAccessController::class,'save'])->whereNumber('business')->middleware(['authority.access:platform-settings,notifications,channel-access,update','throttle:20,1'])->name('channel-access.save');

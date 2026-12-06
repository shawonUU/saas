<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications\Inbox\InboxController;
Route::get('inbox',[InboxController::class,'index'])->middleware('authority.access:platform-settings,notifications,inbox')->name('inbox.index');
Route::get('inbox/count',[InboxController::class,'count'])->middleware(['authority.access:platform-settings,notifications,inbox','throttle:60,1'])->name('inbox.count');
Route::post('inbox/{event}/read',[InboxController::class,'read'])->whereNumber('event')->middleware(['authority.access:platform-settings,notifications,inbox,view','throttle:20,1'])->name('inbox.read');

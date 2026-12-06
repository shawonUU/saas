<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications\Announcements\AnnouncementsController;
Route::get('announcements',[AnnouncementsController::class,'index'])->middleware('authority.access:platform-settings,notifications,announcements')->name('announcements.index');
Route::post('announcements',[AnnouncementsController::class,'store'])->middleware(['authority.access:platform-settings,notifications,announcements,create','throttle:20,1'])->name('announcements.store');

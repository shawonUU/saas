<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Public\Business\Public\Ecommerce\Account\Notifications\NotificationsController;
Route::get('/account/notifications',[NotificationsController::class,'index'])->name('notifications');
Route::post('/account/notifications/read-all',[NotificationsController::class,'readAll'])->middleware('throttle:30,1')->name('notifications.read-all');
Route::post('/account/notifications/{notice}/read',[NotificationsController::class,'read'])->whereNumber('notice')->middleware('throttle:60,1')->name('notifications.read');

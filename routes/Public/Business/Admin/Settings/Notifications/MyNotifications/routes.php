<?php

use App\Http\Controllers\Public\Business\Admin\Settings\Notifications\MyNotifications\NotificationController;
use Illuminate\Support\Facades\Route;

$personalRoutes = static function (): void {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('/latest', [NotificationController::class, 'latest'])->middleware('throttle:120,1')->name('latest');
    Route::post('/read-all', [NotificationController::class, 'readAll'])->middleware('throttle:60,1')->name('read-all');
    Route::post('/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->middleware('throttle:60,1')->name('read');
    Route::post('/preferences', [NotificationController::class, 'preferences'])->middleware('throttle:20,1')->name('preferences');
    Route::post('/pusher-auth', [NotificationController::class, 'pusherAuth'])->middleware('throttle:60,1')->name('pusher-auth');
    Route::post('/push/subscribe', [NotificationController::class, 'subscribe'])->middleware('throttle:10,1')->name('push-subscribe');
    Route::post('/push/unsubscribe', [NotificationController::class, 'unsubscribe'])->middleware('throttle:10,1')->name('push-unsubscribe');
    Route::post('/push/refresh', [NotificationController::class, 'pushRefresh'])->middleware('throttle:30,1')->name('push-refresh');
    Route::post('/mobile/register', [NotificationController::class, 'mobileRegister'])->middleware('throttle:10,1')->name('mobile-register');
    Route::post('/mobile/refresh', [NotificationController::class, 'mobileRefresh'])->middleware('throttle:30,1')->name('mobile-refresh');
    Route::post('/mobile/revoke', [NotificationController::class, 'mobileRevoke'])->middleware('throttle:10,1')->name('mobile-revoke');
    Route::post('/mobile/revoke-all', [NotificationController::class, 'mobileRevokeAll'])->middleware('throttle:10,1')->name('mobile-revoke-all');
    Route::post('/phone/start', [NotificationController::class, 'phoneStart'])->middleware('throttle:3,1')->name('phone-start');
    Route::post('/phone/check', [NotificationController::class, 'phoneCheck'])->middleware('throttle:5,1')->name('phone-check');
    Route::post('/phone/consent', [NotificationController::class, 'phoneConsent'])->middleware('throttle:10,1')->name('phone-consent');
    Route::post('/phone/forget', [NotificationController::class, 'phoneForget'])->middleware('throttle:10,1')->name('phone-forget');
    Route::post('/event-mute', [NotificationController::class, 'mute'])->middleware('throttle:30,1')->name('event-mute');
};

Route::prefix('notifications/my-notifications')->name('notifications.my-notifications.')->group($personalRoutes);

// Previously issued links and installed mobile clients use this prefix.
Route::prefix('business/notifications')->name('business.notifications.')->group($personalRoutes);

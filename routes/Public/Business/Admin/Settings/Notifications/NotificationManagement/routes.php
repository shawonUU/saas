<?php

use App\Http\Controllers\Public\Business\Admin\Settings\Notifications\NotificationManagement\NotificationManagementController;
use Illuminate\Support\Facades\Route;

$managementRoutes = static function (string $page, string $pageName, string $saveName): void {
    Route::get($page, [NotificationManagementController::class, 'index'])->name($pageName);
    Route::post($page, [NotificationManagementController::class, 'save'])->middleware('throttle:30,1')->name($saveName);
    Route::post('automation', [NotificationManagementController::class, 'automation'])->middleware('throttle:15,1')->name('automation-save');
};

Route::prefix('notifications/notification-management')->name('notifications.notification-management.')
    ->group(static fn () => $managementRoutes('/', 'index', 'save'));

// Keep older owner forms and bookmarks on the same controller and throttles.
Route::prefix('business/notifications')->name('business.notifications.')
    ->group(static fn () => $managementRoutes('management', 'management', 'management-save'));

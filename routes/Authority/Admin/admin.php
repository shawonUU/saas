<?php
use Illuminate\Support\Facades\Route;
$domain=config('saas.domain');
// Existing global Business navigation permissions remain a separate feature.
Route::domain('admin.'.$domain)->middleware(['portal.auth:authority','auth.session','business.audit.context'])
    ->prefix('authorization')->name('authority.authorization.')->group(function () {
        require __DIR__.'/Authorization/Permissions/routes.php';
    });
// Authority-only Portal / Admin / Module / Menu / Child Menu route groups.
Route::domain('admin.'.$domain)->middleware(['portal.auth:authority','auth.session','business.audit.context'])
    ->name('authority.admin.')->group(function () {
        Route::prefix('platform-settings/notifications')->name('notifications.')->group(function () {
            require __DIR__.'/PlatformSettings/Notifications/Dashboard/routes.php';
            require __DIR__.'/PlatformSettings/Notifications/Inbox/routes.php';
            require __DIR__.'/PlatformSettings/Notifications/ChannelAccess/routes.php';
            require __DIR__.'/PlatformSettings/Notifications/Announcements/routes.php';
            require __DIR__.'/PlatformSettings/Notifications/Templates/routes.php';
        });
        Route::prefix('platform-settings/navigation')->name('navigation.')->group(function () {
            require __DIR__.'/NavigationManagement/Modules/routes.php';
            require __DIR__.'/NavigationManagement/Menus/routes.php';
            require __DIR__.'/NavigationManagement/ChildMenus/routes.php';
        });
        Route::prefix('authorization')->name('authorization.')->group(function () {
            require __DIR__.'/Authorization/Users/routes.php';
            require __DIR__.'/Authorization/Roles/routes.php';
            require __DIR__.'/Authorization/AccessControl/routes.php';
            require __DIR__.'/Authorization/ExtraPermissions/routes.php';
        });
        Route::prefix('businesses')->name('businesses.')->group(function () {
            require __DIR__.'/Businesses/Directory/routes.php';
            require __DIR__.'/Businesses/Categories/routes.php';
            Route::prefix('subscriptions')->name('subscriptions.')->group(function () {
                require __DIR__.'/Businesses/Subscriptions/Plans/routes.php';
                require __DIR__.'/Businesses/Subscriptions/Assignments/routes.php';
                require __DIR__.'/Businesses/Subscriptions/PaymentMethods/routes.php';
                require __DIR__.'/Businesses/Subscriptions/Payments/routes.php';
            });
            Route::prefix('business-access')->name('access-control.')->group(function () {
                require __DIR__.'/Businesses/AccessControl/routes.php';
            });
        });
    });

// The gateway validates payments server-side; its callback does not require a portal session.
require __DIR__.'/../Payments/Subscription/routes.php';

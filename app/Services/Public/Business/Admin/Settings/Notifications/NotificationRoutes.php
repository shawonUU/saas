<?php

namespace App\Services\Public\Business\Admin\Settings\Notifications;

final class NotificationRoutes
{
    // Used in stored notifications and push messages on the recipient's business host.
    public const INBOX_PATH = '/settings/notifications/my-notifications';

    private const PERSONAL_PREFIX = 'business.admin.settings.notifications.my-notifications.';
    private const MANAGEMENT_PREFIX = 'business.admin.settings.notifications.notification-management.';
    private const LEGACY_PREFIX = 'business.admin.settings.business.notifications.';

    public static function personalWrites(): array
    {
        $names = [];
        foreach ([
            'read', 'read-all', 'preferences', 'pusher-auth',
            'push-subscribe', 'push-unsubscribe', 'push-refresh',
            'mobile-register', 'mobile-refresh', 'mobile-revoke', 'mobile-revoke-all',
            'phone-start', 'phone-check', 'phone-consent', 'phone-forget', 'event-mute',
        ] as $action) {
            $names[] = self::PERSONAL_PREFIX.$action;
            $names[] = self::LEGACY_PREFIX.$action;
        }

        return $names;
    }

    public static function managementWrites(): array
    {
        return [
            self::MANAGEMENT_PREFIX.'save',
            self::MANAGEMENT_PREFIX.'automation-save',
            self::LEGACY_PREFIX.'management-save',
            self::LEGACY_PREFIX.'automation-save',
        ];
    }
}

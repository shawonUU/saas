<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
final class NotificationRoutes
{
    public static function personalWrites(): array {return array_map(fn($name)=>'business.admin.settings.business.notifications.'.$name,['read','read-all','preferences','pusher-auth','push-subscribe','push-unsubscribe','push-refresh','mobile-register','mobile-refresh','mobile-revoke','mobile-revoke-all','phone-start','phone-check','phone-consent','phone-forget','event-mute']);}
    public static function managementWrites(): array {return ['business.admin.settings.business.notifications.management-save','business.admin.settings.business.notifications.automation-save'];}
}

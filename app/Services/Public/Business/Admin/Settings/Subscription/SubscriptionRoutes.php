<?php

namespace App\Services\Public\Business\Admin\Settings\Subscription;

/** Platform billing is business-wide, with independent payment verification. */
final class SubscriptionRoutes
{
    public static function all(): array
    {
        return array_map(fn ($suffix) => 'business.admin.settings.subscription.'.$suffix,
            ['index', 'checkout', 'show', 'gateway', 'proof']);
    }

    public static function writes(): array
    {
        // These authorize a platform payment. Deferred tenant HTTP replay must never charge twice.
        return ['business.admin.settings.subscription.checkout', 'business.admin.settings.subscription.gateway'];
    }
}

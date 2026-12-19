<?php

namespace App\Services\Public\Business\Admin\Sales\Quotations;

use App\Http\Controllers\Public\Business\Admin\Sales\Quotations\QuotationController;
use App\Models\Module;
use Illuminate\Routing\Route;

/** Preserve legacy quotation routes while refusing a globally unavailable feature. */
final class QuotationAvailability
{
    private const WRITES = [
        'business.admin.sales.quotations.store' => 'store',
        'business.admin.sales.quotations.convert' => 'convert',
    ];

    public static function available(): bool
    {
        return Module::where('slug', 'sales')->where('is_active', true)->where('approval_status', 'Approved')
            ->whereHas('menus', fn ($query) => $query->where('slug', 'quotations')
                ->where('is_active', true)->where('approval_status', 'Approved'))->exists();
    }

    public static function ensureAvailable(): void
    {
        abort_unless(self::available(), 403, t('Quotations are not enabled for this platform.', 'এই প্ল্যাটফর্মে কোটেশন চালু নেই।'));
    }

    /** Diagnostic classification only; an active quotation write still needs its normal scope. */
    public static function disabledReason(Route $route): ?string
    {
        $method = self::WRITES[(string) $route->getName()] ?? null;
        // Never exempt a custom handler just because it reused a legacy route name.
        if (!$method || $route->getActionName() !== QuotationController::class.'@'.$method) return null;
        return self::available() ? null : 'Global Sales / Quotations scope is unavailable; the controller refuses this write.';
    }
}

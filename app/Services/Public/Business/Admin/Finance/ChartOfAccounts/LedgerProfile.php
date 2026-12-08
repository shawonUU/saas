<?php

namespace App\Services\Public\Business\Admin\Finance\ChartOfAccounts;

use App\Models\Accounts\Account;
use App\Models\Business;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use Closure;
use Illuminate\Database\Eloquent\Builder;

final class LedgerProfile
{
    /** Active accounts available for a new manual voucher. */
    public static function selectable(Business $business): Builder
    {
        return self::accounts($business)
            ->whereNull('accounts.deleted_at')
            ->where('accounts.is_active', true);
    }

    /** The tenant's chart also keeps every account with journal history visible. */
    public static function chart(Business $business): Builder
    {
        return self::accounts($business, static function (Builder $accounts): void {
            $accounts->orWhereExists(static function ($history): void {
                $history->selectRaw('1')->from('journal_lines as account_history')
                    ->whereColumn('account_history.account_id', 'accounts.id')
                    ->whereColumn('account_history.business_id', 'accounts.business_id');
            });
        });
    }

    /** Use the account ID from the report's left join, so its branch and date limits apply. */
    public static function withActivity(Business $business, string $joinedAccountColumn): Builder
    {
        return self::accounts($business, static function (Builder $accounts) use ($joinedAccountColumn): void {
            $accounts->orWhereNotNull($joinedAccountColumn);
        });
    }

    private static function accounts(Business $business, ?Closure $includeActivity = null): Builder
    {
        $outsideProfile = array_diff_key(Accounting::DEFAULTS, CategoryLedgerDefaults::forBusiness($business));
        $excludedCodes = array_map('strval', array_keys($outsideProfile));

        return Account::query()->where('accounts.business_id', $business->id)
            ->where(static function (Builder $accounts) use ($excludedCodes, $includeActivity): void {
                $accounts->where('accounts.is_system', false)
                    ->orWhereNotIn('accounts.code', $excludedCodes);
                if ($includeActivity !== null) {
                    $includeActivity($accounts);
                }
            });
    }
}

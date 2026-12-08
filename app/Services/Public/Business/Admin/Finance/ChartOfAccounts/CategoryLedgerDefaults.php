<?php

namespace App\Services\Public\Business\Admin\Finance\ChartOfAccounts;

use App\Models\Business;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use LogicException;

class CategoryLedgerDefaults
{
    /** @return array<int, array{string, string}> */
    public static function forBusiness(Business $business): array
    {
        $profiles = config('category_ledgers');
        if (!isset($profiles['common'], $profiles['categories'])) {
            throw new LogicException('Missing category_ledgers configuration. Refresh the Laravel configuration cache.');
        }

        $slug = $business->category_id === null ? null : $business->category()->value('slug');
        $codes = array_merge($profiles['common'], $profiles['categories'][$slug] ?? []);
        $keys = array_fill_keys($codes, true);
        $unknown = array_diff_key($keys, Accounting::DEFAULTS);
        if ($unknown) {
            throw new LogicException('Unknown ledger codes in category_ledgers configuration: '.implode(', ', array_keys($unknown)));
        }

        return array_intersect_key(Accounting::DEFAULTS, $keys);
    }
}

<?php

namespace App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries;

use App\Models\Business;
use App\Models\Accounts\{Account, Journal, JournalLine};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Accounting
{

    public const DEFAULTS = [
        // ASSETS: 1000 - 1999
        '1000' => ['Cash in Hand', 'asset'],
        '1010' => ['Petty Cash', 'asset'],
        '1100' => ['Bank Account', 'asset'],
        '1110' => ['Mobile Banking', 'asset'],
        '1150' => ['Gateway Clearing', 'asset'],

        '1200' => ['Accounts Receivable', 'asset'],
        '1230' => ['Supplier Advances', 'asset'],

        '1300' => ['Inventory', 'asset'],
        '1310' => ['Raw Materials Inventory', 'asset'],
        '1340' => ['Packaging Materials Inventory', 'asset'],

        '1440' => ['VAT Input Receivable', 'asset'],


        // LIABILITIES: 2000 - 2999
        '2000' => ['Accounts Payable', 'liability'],

        '2100' => ['VAT Payable', 'liability'],

        '2200' => ['Customer Advances Received', 'liability'],



        // EQUITY: 3000 - 3999
        '3000' => ['Owner Capital', 'equity'],
        '3010' => ['Opening Equity', 'equity'],
        '3030' => ['Owner Drawings', 'equity'],
        '3040' => ['Retained Earnings', 'equity'],

        // INCOME: 4000 - 4999
        '4000' => ['Sales Revenue', 'income'],
        '4010' => ['Product Sales Revenue', 'income'],
        '4030' => ['Food and Beverage Revenue', 'income'],

        '4100' => ['Delivery Revenue', 'income'],

        '4200' => ['Sales Returns', 'income'],
        '4210' => ['Sales Discounts', 'income'],
        '4230' => ['Other Operating Income', 'income'],


        // COST OF SALES: 5000 - 5999
        '5000' => ['Cost of Goods Sold', 'expense'],
        '5040' => ['Food and Beverage Cost', 'expense'],
        '5060' => ['Packaging Cost', 'expense'],
        '5070' => ['Freight and Carriage Inward', 'expense'],
        '5080' => ['Inventory Write-off', 'expense'],
        '5090' => ['Inventory Damage and Expiry', 'expense'],

        '5100' => ['Purchase Price Variance', 'expense'],
        '5120' => ['Production Wastage', 'expense'],

        // OPERATING EXPENSES: 6000 - 6999
        '6000' => ['Operating Expenses', 'expense'],
        '6010' => ['Salary and Wages Expense', 'expense'],
        '6020' => ['Rent Expense', 'expense'],
        '6030' => ['Electricity Expense', 'expense'],
        '6040' => ['Water and Gas Expense', 'expense'],
        '6050' => ['Internet and Telephone Expense', 'expense'],

        '6100' => ['Marketing and Advertising Expense', 'expense'],
        '6110' => ['Delivery and Courier Expense', 'expense'],
        '6130' => ['Payment Gateway Fees', 'expense'],
        '6140' => ['Bank Charges', 'expense'],

        '6230' => ['Cleaning Expense', 'expense'],

    ];

    // ONLY TWO BUSINESS CATEGORY PROFILES are supported here.
    // No config file, extra service class, or migration is required.
    // DEFAULTS above is the 44-ledger dictionary (not auto-created for every business).
    private const COMMON_CODES = [
        '1000', '1010', '1100', '1110', '1200', '2000', '3000', '3010', '3030',
        '3040', '4230', '6000', '6010', '6020', '6030', '6050', '6140',
    ];

    private const TRADE_CODES = [
        '1150', '1230', '1300', '1440', '2100', '2200', '4000', '4100', '4200',
        '4210', '5000', '5100', '6110', '6130',
    ];

    private const RETAIL_CODES = [
        '4010', '5070', '5080', '6100',
    ];

    private const RESTAURANT_CODES = [
        '1310', '1340', '4030', '5040', '5060', '5090', '5120', '6040', '6230',
    ];

    /**
     * BusinessCategory.slug is the source of truth, never the business name or ID.
     * `retail` is a compatibility alias for the seeded `general-retail` category.
     * Unknown category => fail closed. Never initialize an unrelated chart.
     *
     * @return array<string, array{0:string, 1:string}>
     */
    public function defaultsForBusiness(Business $business): array
    {
        $slug = strtolower(trim((string) ($business->category?->slug ?? '')));
        $specific = match ($slug) {
            'general-retail', 'retail' => self::RETAIL_CODES,
            'restaurant' => self::RESTAURANT_CODES,
            default => throw ValidationException::withMessages([
                'category' => 'Unsupported business category. Only Retail and Restaurant ledgers are configured.',
            ]),
        };

        $codes = array_unique(array_merge(self::COMMON_CODES, self::TRADE_CODES, $specific));
        $defaults = array_intersect_key(self::DEFAULTS, array_fill_keys($codes, true));
        if (count($defaults) !== count($codes)) {
            throw new \LogicException('A category ledger code is missing from Accounting::DEFAULTS.');
        }
        return $defaults;
    }

    /**
     * Persist ONLY the selected category's accounts for a business.
     * Previously created unrelated SYSTEM accounts with no history are removed.
     * An unrelated account with journal history is retained (inactive) for audit,
     * and custom user-created accounts are always left untouched.
     */
    public function ensure(Business $business): void
    {
        DB::transaction(function () use ($business): void {
            $defaults = $this->defaultsForBusiness($business);
            $this->ensureAccounts($business, $defaults);
            $this->pruneUnusedSystemAccounts($business, $defaults);
        });
    }

    private function ensureAccounts(Business $business, array $defaults): void
    {
        foreach ($defaults as $code => [$name, $type]) {
            $account = Account::firstOrCreate(
                ['business_id' => $business->id, 'code' => (string) $code],
                ['name' => $name, 'type' => $type, 'is_system' => true, 'is_active' => true]
            );
            // System accounts may have been inactivated by an earlier category change.
            if ((bool) $account->is_system && ! (bool) $account->is_active) {
                $account->update(['is_active' => true]);
            }
        }
    }

    private function pruneUnusedSystemAccounts(Business $business, array $defaults): void
    {
        // Never remove custom accounts, nor accounts linked to a posted journal.
        $stale = Account::where('business_id', $business->id)
            ->where('is_system', true)
            ->whereNotIn('code', array_map('strval', array_keys($defaults)))
            ->orderBy('id')->lockForUpdate()->get();
        if ($stale->isEmpty()) return;

        // Manual vouchers keep their selected account IDs inside draft_lines JSON,
        // so unposted drafts need protection even though no FK points to accounts.
        $draftIds = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('manual_journals')) {
            DB::table('manual_journals')
                ->where('business_id', $business->id)
                ->whereNull('journal_id')
                ->whereNotNull('draft_lines')
                ->select('id', 'draft_lines')
                ->orderBy('id')
                ->chunkById(200, static function ($drafts) use (&$draftIds): void {
                    foreach ($drafts as $draft) {
                        $lines = json_decode((string) $draft->draft_lines, true);
                        if (! is_array($lines)) continue;
                        foreach ($lines as $line) {
                            if (is_array($line) && isset($line['account_id'])) {
                                $draftIds[(int) $line['account_id']] = true;
                            }
                        }
                    }
                });
        }

        foreach ($stale as $account) {
            if (isset($draftIds[(int) $account->id])) continue;
            if (JournalLine::where('business_id', $business->id)
                ->where('account_id', $account->id)->exists()) {
                if ((bool) $account->is_active) $account->update(['is_active' => false]);
                continue;
            }
            $account->delete();
        }
    }

    /**
     * No automatic ledger creation for a code outside this business category.
     * Custom accounts and old reversal accounts must already exist in the DB.
     */
    private function assertAllowedPostingAccounts(Business $business, string $source, array $lines, array $defaults): void
    {
        foreach ($lines as [$code]) {
            $code = (string) $code;
            if (isset($defaults[$code])) continue;

            // Manual journals can use custom account numbers (>=8000). A historic
            // system account can only be used for an explicit journal correction
            // or cancellation, never for a new operational posting.
            if (! in_array($source, ['manual', 'order_cancel'], true)) {
                throw ValidationException::withMessages([
                    'journal' => 'Ledger '.$code.' is not allowed for this business category.',
                ]);
            }
            $account = Account::where('business_id', $business->id)
                ->where('code', $code)->where('is_active', true)->first();
            if (! $account) {
                throw ValidationException::withMessages(['journal' => 'Account '.$code.' does not exist or is inactive.']);
            }
            if (! (bool) $account->is_system && (int) $code >= 8000) continue;
            if ((bool) $account->is_system && JournalLine::where('business_id', $business->id)
                ->where('account_id', $account->id)->exists()) continue;

            throw ValidationException::withMessages([
                'journal' => 'Ledger '.$code.' is not allowed for this business category.',
            ]);
        }
    }
    public function post(
        Business $business,
        string $source,
        int $sourceId,
        string $memo,
        array $entries
    ): void {
        DB::transaction(function () use ($business, $source, $sourceId, $memo, $entries) {
            // The existing source services used incorrect account codes in old builds.
            // Remap them HERE to the correct permitted category ledgers without
            // editing another application file or creating a new config.
            $legacy = match ($source) {
                'gateway_settlement' => ['6200' => '6130'], // gateway fee, not scholarship
                'purchase_return' => ['6100' => '5100'],   // price variance, not marketing
                default => [],
            };
            foreach ($legacy as $wrong => $right) {
                if (! array_key_exists($wrong, $entries)) continue;
                if (array_key_exists($right, $entries)) {
                    throw ValidationException::withMessages(['journal' => 'Conflicting legacy and corrected ledger codes.']);
                }
                $entries[$right] = $entries[$wrong];
                unset($entries[$wrong]);
            }
            if($source==='opening')\App\Services\Public\Business\Admin\Configurations\Products\CatalogPostingGuard::checkVariant($business,$sourceId,$source);
            \App\Services\Public\Business\Admin\Inventory\Movements\InventoryPostingGuard::check($business,$source,$sourceId);
            \App\Services\Public\Business\Admin\Sales\SalesPostingGuard::check($business,$source,$sourceId);
            \App\Services\Public\Business\Admin\Finance\FinancePostingGuard::check($business,$source,$sourceId);
            if ($source==='purchase' && !DB::table('purchases')->where('business_id',$business->id)->where('id',$sourceId)->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first()) throw ValidationException::withMessages(['purchase'=>'Receipt posting is not authorized.']);

            $debit = 0;
            $credit = 0;
            $filtered = [];

            foreach ($entries as $code => $amounts) {
                $d = round((float) ($amounts[0] ?? 0), 2);
                $c = round((float) ($amounts[1] ?? 0), 2);

                if ($d < 0 || $c < 0) {
                    throw ValidationException::withMessages([
                        'journal' => 'Negative debit/credit is not allowed.',
                    ]);
                }

                if ($d == 0 && $c == 0) {
                    continue;
                }

                if ($d > 0 && $c > 0) {
                    throw ValidationException::withMessages([
                        'journal' => 'One account cannot be both debit and credit on the same line.',
                    ]);
                }

                $debit += (int) round($d * 100);
                $credit += (int) round($c * 100);

                $filtered[] = [
                    (string) $code,
                    $d,
                    $c,
                ];
            }

            if ($debit !== $credit || $debit === 0) {
                throw ValidationException::withMessages([
                    'journal' => 'Unbalanced transaction.',
                ]);
            }

            $exists = Journal::where('business_id', $business->id)
                ->where('source_type', $source)
                ->where('source_id', $sourceId)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'journal' => 'Transaction already posted.',
                ]);
            }

            $defaults = $this->defaultsForBusiness($business);
            $this->assertAllowedPostingAccounts($business, $source, $filtered, $defaults);
            $this->ensureAccounts($business, $defaults);

            $branch=app(\App\Services\Public\Business\Admin\Configurations\Branch\LedgerLocation::class)->branch($business,$source,$sourceId);
            $operationalDate=app(\App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BranchDayService::class)->postingDate($business,$branch);
            $journal = Journal::create([
                'business_id' => $business->id,
                'branch_id' => $branch, 'branch_business_date' => $operationalDate,
                'source_type' => $source,
                'source_id' => $sourceId,
                'memo' => $memo,
                'posted_at' => now(),
            ]);

            foreach ($filtered as [$code, $d, $c]) {
                $account = Account::where('business_id', $business->id)
                    ->where('code', $code)
                    ->where('is_active', true)
                    ->firstOrFail();

                JournalLine::create([
                    'business_id' => $business->id,
                    'journal_id' => $journal->id,
                    'account_id' => $account->id,
                    'debit' => $d,
                    'credit' => $c,
                ]);
            }
        });
    }

    public function lines(Business $business, $query)
    {
        return $query->where(
            'journal_lines.business_id',
            $business->id
        );
    }
}

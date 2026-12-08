<?php

namespace App\Services\Public\Business\Admin\Inventory\StockIn;

use App\Models\Accounts\Account;
use App\Models\Business;
use App\Models\Configurations\Variant;
use App\Models\Inventory\{StockMovement, WarehouseStock};
use App\Models\Public\Business\Admin\Inventory\StockIn\StockInReceipt;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Services\Public\Business\Admin\Configurations\Products\CatalogPostingGuard;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Services\Public\Business\Admin\Inventory\Movements\{Inventory, InventoryDocumentService};
use App\Services\Public\Business\Admin\Settings\Business\BusinessDate\{BranchDayService, BusinessDateService};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class StockInService extends InventoryDocumentService
{
    public const TYPES = ['opening_balance', 'owner_contribution', 'free_receipt'];

    protected function action(): string { return Actions::STOCK_IN; }
    protected function model(): string { return StockInReceipt::class; }

    protected function rules(): array
    {
        return [
            'type' => 'required|in:'.implode(',', self::TYPES),
            'warehouse_id' => 'required|integer|min:1',
            'reference' => 'required|string|max:80',
            'note' => 'nullable|string|max:255',
            'items' => 'required|array|min:1|max:50',
            'items.*' => 'required|array:variant_id,quantity,unit_cost',
            'items.*.variant_id' => 'required|integer|min:1|distinct',
            'items.*.quantity' => 'required|numeric|decimal:0,3|gt:0|max:999999',
            'items.*.unit_cost' => 'required|numeric|decimal:0,2|between:0,99999999',
            'purchase_id' => 'prohibited',
            'purchase_order_id' => 'prohibited',
            'supplier_id' => 'prohibited',
        ];
    }

    protected function variant(Business $business, int $id): Variant
    {
        $variant = Variant::where('business_id', $business->id)->whereNull('deleted_at')
            ->where('is_active', true)->where('approval_status', 'Approved')->lockForUpdate()->findOrFail($id);
        $product = $variant->product()->where('business_id', $business->id)->where('is_active', true)
            ->where('approval_status', 'Approved')->where('track_stock', true)->lockForUpdate()->first();
        if (!$product || (float) $variant->stock < 0 || (float) $variant->cost < 0) {
            $this->fail(t('Select an approved, stock-tracked product with valid stock and cost.', 'সঠিক মজুত ও মূল্যসহ একটি অনুমোদিত স্টক-ট্র্যাক করা পণ্য নির্বাচন করুন।'), 'items');
        }
        return $variant;
    }

    /** Return cents for the extended value, rounded half-up from three quantity decimals. */
    private function lineValue(string $type, mixed $quantity, mixed $cost): int
    {
        // Split the whole and fractional quantity so the intermediate product fits a 64-bit integer.
        $units = (int) round((float) $quantity * 1000);
        $cents = (int) round((float) $cost * 100);
        if ($units <= 0 || $units > 999999000 || $cents < 0 || $cents > 9999999900) {
            $this->fail(t('Invalid receipt quantity or unit cost.', 'গ্রহণের পরিমাণ বা একক মূল্য সঠিক নয়।'), 'items');
        }
        $value = intdiv($units, 1000) * $cents + intdiv(($units % 1000) * $cents + 500, 1000);
        if (($type === 'free_receipt' && $cents !== 0) || ($type !== 'free_receipt' && $value === 0)) {
            $this->fail(t('A free receipt requires zero cost. Each opening or contribution line needs a positive value.', 'বিনামূল্যের পণ্যের একক মূল্য শূন্য হতে হবে। প্রারম্ভিক মজুত বা মালিকের অবদানের প্রতিটি লাইনের মূল্য ধনাত্মক হতে হবে।'), 'items');
        }
        return $value;
    }

    protected function createDocument(Business $business, array $data, array $identity): Model
    {
        $warehouse = $this->warehouse($business, (int) $data['warehouse_id']);
        $branch = (int) $warehouse->branch_id;
        $locations = app(DocumentLocation::class);
        $locations->verify($business, $branch, (int) $warehouse->id);
        abort_unless($locations->currentId($business) === $branch, 403);

        $reference = trim($data['reference']);
        if ($reference === '' || StockInReceipt::where('business_id', $business->id)->where('reference', $reference)->exists()) {
            $this->fail(t('Enter a new receipt reference for this business.', 'এই ব্যবসার জন্য নতুন রিসিট রেফারেন্স লিখুন।'), 'reference');
        }

        $lines = [];
        $total = 0;
        foreach ($data['items'] as $item) {
            $value = $this->lineValue($data['type'], $item['quantity'], $item['unit_cost']);
            $total += $value;
            // Keep totals exactly representable in the application's posted-money and approval limits.
            if ($total > 99999999999999) {
                $this->fail(t('Receipt value exceeds the accounting limit.', 'রিসিটের মোট মূল্য হিসাবের সীমা অতিক্রম করেছে।'), 'items');
            }
            $variant = $this->variant($business, (int) $item['variant_id']);
            $lines[] = [
                'business_id' => $business->id, 'variant_id' => $variant->id,
                'quantity' => $item['quantity'], 'unit_cost' => $item['unit_cost'], 'total' => $value / 100,
            ];
        }
        $receipt = StockInReceipt::create($identity + [
            'code' => getGenerateCode(StockInReceipt::where('business_id', $business->id), 'code', 'SI-'.$business->id),
            'branch_id' => $branch, 'warehouse_id' => $warehouse->id, 'reference' => $reference,
            'type' => $data['type'], 'note' => $data['note'] ?? null, 'total' => $total / 100,
        ]);
        foreach ($lines as $line) {
            $receipt->items()->create($line + ['code' => 'SIL-'.$receipt->id.'-'.$line['variant_id']]);
        }
        return $receipt;
    }

    private function items(Business $business, Model $receipt)
    {
        return $receipt->items()->where('business_id', $business->id)->whereNull('deleted_at')
            ->orderBy('variant_id')->lockForUpdate()->get();
    }

    public function snapshot(Business $business, int $id): array
    {
        $receipt = $this->document($business, $id);
        $items = [];
        foreach ($this->items($business, $receipt) as $item) {
            $items[] = [
                'variant_id' => (int) $item->variant_id, 'quantity' => $item->quantity,
                'cost' => $item->unit_cost, 'total' => $item->total,
            ];
        }
        return [
            'number' => $receipt->code, 'type' => $receipt->type, 'reference' => $receipt->reference,
            'branch_id' => (int) $receipt->branch_id, 'warehouse_id' => (int) $receipt->warehouse_id,
            'notes' => $receipt->note, 'total' => $receipt->total, 'items' => $items,
        ];
    }

    protected function validateDocument(Business $business, Model $document): void
    {
        $warehouse = app(DocumentLocation::class)->verify($business, (int) $document->branch_id, (int) $document->warehouse_id);
        $items = $this->items($business, $document);
        if (!in_array($document->type, self::TYPES, true) || $items->isEmpty() || trim($document->reference) === '') {
            $this->fail(t('The stock receipt is incomplete.', 'স্টক ইন রিসিট অসম্পূর্ণ।'));
        }
        $total = 0;
        foreach ($items as $item) {
            $variant = $this->variant($business, (int) $item->variant_id);
            CatalogPostingGuard::checkVariant($business, (int) $variant->id, 'stock_in');
            $value = $this->lineValue($document->type, $item->quantity, $item->unit_cost);
            if ($value !== (int) round((float) $item->total * 100)) {
                $this->fail(t('Receipt line value changed.', 'রিসিট লাইনের মূল্য পরিবর্তিত হয়েছে।'));
            }
            $total += $value;
            if ($document->type === 'opening_balance') {
                // An unlocated legacy movement cannot prove that this warehouse had no earlier receipts.
                $movements = StockMovement::where('business_id', $business->id)->where('variant_id', $variant->id)
                    ->where(function ($query) use ($warehouse) {
                        $query->where('warehouse_id', $warehouse->id)->orWhereNull('warehouse_id');
                    });
                $balances = WarehouseStock::where('business_id', $business->id)->where('variant_id', $variant->id)
                    ->orderBy('warehouse_id')->lockForUpdate()->pluck('quantity', 'warehouse_id');
                $unallocated = round((float) $variant->stock - (float) $balances->sum(), 3) !== 0.0;
                if ($unallocated || (float) $balances->get($warehouse->id, 0) !== 0.0 || $movements->lockForUpdate()->first(['id'])) {
                    $this->fail(t('Opening stock already exists or movements have started for this item in this warehouse.', 'এই গুদামে পণ্যটির প্রারম্ভিক মজুত আছে অথবা মজুত লেনদেন শুরু হয়েছে।'), 'items');
                }
            }
        }
        if ($total !== (int) round((float) $document->total * 100)) {
            $this->fail(t('Receipt total changed.', 'রিসিটের মোট মূল্য পরিবর্তিত হয়েছে।'));
        }
    }

    protected function postDocument(Business $business, Model $document): void
    {
        $days = app(BusinessDateService::class);
        $current = $days->current($business);
        $day = $current->newQuery()->whereKey($current->id)->lockForUpdate()->firstOrFail();
        if ($days->status($day)['overdue']) {
            $this->fail(t('Close the overdue business day before posting stock.', 'স্টক পোস্ট করার আগে মেয়াদোত্তীর্ণ ব্যবসায়িক দিন বন্ধ করুন।'));
        }
        $date = $day->open_date->toDateString();
        $branchDate = app(BranchDayService::class)->postingDate($business, (int) $document->branch_id);
        $mysql = DB::getDriverName() === 'mysql';
        if ($mysql) {
            $previous = DB::selectOne('SELECT @saas_business_date AS value')->value;
            DB::statement('SET @saas_business_date=?', [$date]);
        }
        try {
            $inventory = app(Inventory::class);
            foreach ($this->items($business, $document) as $item) {
                $variant = $this->variant($business, (int) $item->variant_id);
                $qty = (float) $item->quantity;
                $cost = (float) $item->unit_cost;
                $oldQty = (float) $variant->stock;
                $average = round(($oldQty * (float) $variant->cost + $qty * $cost) / ($oldQty + $qty), 2);
                $variant->update(['cost' => $average]);
                $inventory->move($business, $variant, $qty, 'stock_in', $cost, 'stock_in', $document->id, $document->reference, (int) $document->warehouse_id);
            }
            if ($document->type !== 'free_receipt') {
                $this->postValue($business, $document);
            }
            $document->update(['posting_business_date' => $branchDate ?? $date]);
        } finally {
            if ($mysql) DB::statement('SET @saas_business_date=?', [$previous]);
        }
    }

    private function postValue(Business $business, Model $receipt): void
    {
        $credit = $receipt->type === 'opening_balance' ? '3010' : '3000';
        $amount = (float) $receipt->total;
        // A business may have a category-specific chart without Inventory until its first receipt.
        foreach (['1300', $credit] as $code) {
            [$name, $type] = Accounting::DEFAULTS[$code];
            $account = Account::firstOrCreate(['business_id' => $business->id, 'code' => $code], [
                'name' => $name, 'type' => $type, 'is_system' => true, 'is_active' => true,
            ]);
            if ($account->deleted_at || !$account->is_active || $account->type !== $type) {
                $this->fail(t('The required inventory or equity account is unavailable.', 'প্রয়োজনীয় মজুত বা মূলধন হিসাবটি ব্যবহারযোগ্য নয়।'));
            }
        }
        app(Accounting::class)->post($business, 'stock_in', $receipt->id, 'Stock In '.$receipt->reference, [
            '1300' => [$amount, 0], $credit => [0, $amount],
        ]);
    }
}

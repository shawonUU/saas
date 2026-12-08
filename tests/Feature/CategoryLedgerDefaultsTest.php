<?php

namespace Tests\Feature;

use App\Models\Accounts\Account;
use App\Models\Accounts\Journal;
use App\Models\Accounts\ManualJournal;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\Configurations\Product;
use App\Models\Configurations\Variant;
use App\Models\Public\Business\Admin\Inventory\Movements\Wastage\Wastage;
use App\Models\User;
use App\Services\Public\Business\Admin\Finance\ChartOfAccounts\LedgerProfile;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CategoryLedgerDefaultsTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $slug): Business
    {
        $owner = User::create([
            'name' => 'Owner', 'email' => $slug.'@example.test', 'approval_status' => 'Approved',
        ]);
        $category = BusinessCategory::firstOrCreate(['slug' => $slug], [
            'name' => ucfirst($slug), 'approval_status' => 'Approved',
        ]);

        return Business::create([
            'owner_id' => $owner->id, 'category_id' => $category->id,
            'name' => ucfirst($slug), 'domain' => $slug.'-shop', 'approval_status' => 'Approved',
        ]);
    }

    public function test_provisioning_respects_the_tenant_category_and_is_repeatable(): void
    {
        $accounting = app(Accounting::class);
        $profiles = [
            'retail' => [['1000', '6000', '1300'], ['4030', '4040', '4080']],
            'general-retail' => [['1300'], ['4040', '4080']],
            'clothing' => [['1300'], ['4040', '4080']],
            'grocery' => [['1300'], ['4040', '4080']],
            'restaurant' => [['4030', '5120'], ['4040', '1370']],
            'pharmacy' => [['1370', '4080'], ['4030', '4040']],
            'school' => [['4040', '6200'], ['4030', '4080']],
            'manufacturing' => [['1320', '5030'], ['4030', '4040']],
            'service' => [['4020'], ['1320', '4040']],
            'unmapped' => [['1000', '6000'], ['4030', '4040', '4080', '5120']],
        ];

        foreach ($profiles as $category => [$included, $excluded]) {
            $business = $this->business($category);
            $accounting->ensure($business);
            $accounts = Account::where('business_id', $business->id);
            $originalIds = (clone $accounts)->orderBy('id')->pluck('id')->all();

            foreach ($included as $code) {
                $this->assertTrue((clone $accounts)->where('code', $code)->exists(), "$category missing $code");
            }
            foreach ($excluded as $code) {
                $this->assertFalse((clone $accounts)->where('code', $code)->exists(), "$category received $code");
            }

            $accounting->ensure($business);
            $this->assertSame($originalIds, $accounts->orderBy('id')->pluck('id')->all());
        }
    }

    public function test_changing_a_loaded_category_provisions_the_new_profile_and_retains_existing_ids(): void
    {
        $business = $this->business('restaurant');
        $business->load('category');
        $accounting = app(Accounting::class);
        $accounting->ensure($business);
        $food = Account::where('business_id', $business->id)->where('code', '4030')->firstOrFail();

        $pharmacy = BusinessCategory::create(['slug' => 'pharmacy', 'name' => 'Pharmacy', 'approval_status' => 'Approved']);
        $business->update(['category_id' => $pharmacy->id]);
        $accounting->ensure($business);

        $this->assertDatabaseHas('accounts', ['business_id' => $business->id, 'id' => $food->id, 'code' => '4030']);
        $this->assertFalse(LedgerProfile::selectable($business)->whereKey($food->id)->exists());
        $this->assertTrue(LedgerProfile::selectable($business)->where('accounts.code', '4080')->exists());
    }

    public function test_unused_legacy_defaults_are_hidden_and_customizations_survive(): void
    {
        $business = $this->business('retail');
        $cash = Account::create([
            'business_id' => $business->id, 'code' => '1000', 'name' => 'Store till',
            'type' => 'asset', 'is_system' => true, 'is_active' => false,
        ]);
        $legacy = Account::create([
            'business_id' => $business->id, 'code' => '4080', 'name' => 'Medicine Sales Revenue',
            'type' => 'income', 'is_system' => true, 'is_active' => true,
        ]);
        $custom = Account::create([
            'business_id' => $business->id, 'code' => '8001', 'name' => 'Display allowance',
            'type' => 'income', 'is_system' => false, 'is_active' => true,
        ]);

        app(Accounting::class)->ensure($business);
        $this->assertSame('Store till', $cash->fresh()->name);
        $this->assertFalse((bool) $cash->fresh()->is_active);
        $this->assertTrue((bool) $legacy->fresh()->is_active);
        $this->assertFalse(LedgerProfile::chart($business)->whereKey($legacy->id)->exists());
        $this->assertFalse(LedgerProfile::selectable($business)->whereKey($cash->id)->exists());
        $this->assertTrue(LedgerProfile::selectable($business)->whereKey($custom->id)->exists());
    }

    public function test_approved_wastage_posts_outside_the_default_profile_and_keeps_history_visible(): void
    {
        $business = $this->business('retail');
        $accounting = app(Accounting::class);
        $accounting->ensure($business);
        $this->assertDatabaseMissing('accounts', ['business_id' => $business->id, 'code' => '5120']);

        $product = Product::create(['business_id' => $business->id, 'name' => 'Rice', 'sku' => 'RICE', 'price' => 30, 'cost' => 25]);
        $variant = Variant::create(['business_id' => $business->id, 'product_id' => $product->id, 'sku' => 'RICE-1', 'price' => 30, 'cost' => 25]);
        $wastage = Wastage::create([
            'business_id' => $business->id, 'variant_id' => $variant->id,
            'warehouse_id' => app(Inventory::class)->main($business)->id,
            'quantity' => 1, 'unit_cost' => 25, 'reason' => 'Spillage', 'request_key' => (string) Str::uuid(),
            'approval_status' => 'Approved', 'posting_status' => 'posting',
        ]);
        $accounting->post($business, 'restaurant_wastage', $wastage->id, 'Stock wastage', [
            '5120' => [25, 0], '1300' => [0, 25],
        ]);

        $expense = Account::where('business_id', $business->id)->where('code', '5120')->firstOrFail();
        $journal = Journal::where('business_id', $business->id)->where('source_type', 'restaurant_wastage')
            ->where('source_id', $wastage->id)->firstOrFail();
        $this->assertEquals(25, $journal->lines()->where('account_id', $expense->id)->sum('debit'));
        $this->assertEquals(25, $journal->lines()->sum('credit'));
        $this->assertTrue(LedgerProfile::chart($business)->whereKey($expense->id)->exists());
        $this->assertFalse(LedgerProfile::selectable($business)->whereKey($expense->id)->exists());
        $this->assertDatabaseMissing('accounts', ['business_id' => $business->id, 'code' => '4030']);
    }

    public function test_manual_posting_cannot_provision_an_unselected_specialist_account(): void
    {
        $business = $this->business('retail');
        $voucher = ManualJournal::create([
            'business_id' => $business->id, 'reference_no' => 'JV-0001', 'voucher_type' => 'JV',
            'description' => 'Manual entry', 'approval_status' => 'Approved', 'posting_status' => 'posting',
        ]);

        try {
            app(Accounting::class)->post($business, 'manual', $voucher->id, $voucher->description, [
                '1000' => [25, 0], '4080' => [0, 25],
            ]);
            $this->fail('A manual posting created an account outside the profile.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame(Account::class, $exception->getModel());
        }

        $this->assertDatabaseMissing('accounts', ['business_id' => $business->id, 'code' => '4080']);
        $this->assertDatabaseMissing('journals', ['business_id' => $business->id, 'source_type' => 'manual', 'source_id' => $voucher->id]);
    }
}

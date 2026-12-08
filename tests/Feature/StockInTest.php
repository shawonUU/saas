<?php

namespace Tests\Feature;

use App\Models\Accounts\Account;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessRole;
use App\Models\BusinessUser;
use App\Models\BusinessUserAccess;
use App\Models\Configurations\Product;
use App\Models\Configurations\Supplier;
use App\Models\Configurations\Variant;
use App\Models\Configurations\Warehouse;
use App\Models\Menu;
use App\Models\Module;
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Models\Public\Business\Admin\Configurations\Branch\Branch;
use App\Models\User;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Inventory\StockIn\StockInService;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class StockInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModuleMenuSeeder::class);
    }

    private function tenant(string $domain = 'stock-in-test'): array
    {
        $owner = User::create(['name' => 'Owner', 'email' => $domain.'@example.test', 'approval_status' => 'Approved']);
        $business = Business::create([
            'owner_id' => $owner->id, 'category_id' => BusinessCategory::where('slug', 'retail')->firstOrFail()->id,
            'name' => 'Inventory shop', 'domain' => $domain, 'approval_status' => 'Approved',
        ]);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Owner', 'is_owner' => true, 'approval_status' => 'Approved']);
        $actor = BusinessUser::create([
            'business_id' => $business->id, 'role_id' => $role->id, 'user_id' => $owner->id, 'name' => $owner->name,
            'email' => $owner->email, 'password' => 'secret-secret', 'approval_status' => 'Approved',
        ]);

        return [$business, $actor, app(Inventory::class)->main($business)];
    }

    private function item(Business $business, string $sku = 'RICE'): Variant
    {
        $product = Product::create([
            'business_id' => $business->id, 'name' => $sku, 'sku' => $sku,
            'price' => 15, 'cost' => 0, 'track_stock' => true, 'is_active' => true, 'approval_status' => 'Approved',
        ]);
        return Variant::create([
            'business_id' => $business->id, 'product_id' => $product->id, 'sku' => $sku.'-1',
            'price' => 15, 'cost' => 0, 'stock' => 0, 'is_active' => true, 'approval_status' => 'Approved',
        ]);
    }

    private function data(Warehouse $warehouse, Variant $variant, string $type, int $quantity, string $cost): array
    {
        return [
            'request_key' => (string) Str::uuid(), 'type' => $type,
            'warehouse_id' => $warehouse->id, 'reference' => (string) Str::uuid(),
            'items' => [['variant_id' => $variant->id, 'quantity' => $quantity, 'unit_cost' => $cost]],
        ];
    }

    private function expectValidation(callable $operation, ?string $field = null): void
    {
        try {
            $operation();
            $this->fail('Expected a validation error.');
        } catch (ValidationException $error) {
            $this->assertNotEmpty($error->errors());
            if ($field !== null) {
                $this->assertArrayHasKey($field, $error->errors());
            }
        }
    }

    private function journalLines(Business $business, int $receiptId): array
    {
        return DB::table('journals as j')->join('journal_lines as l', 'l.journal_id', '=', 'j.id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.business_id', $business->id)->where('j.source_type', 'stock_in')->where('j.source_id', $receiptId)
            ->orderBy('a.code')->get(['a.code', 'l.debit', 'l.credit'])
            ->map(fn ($line) => [(string) $line->code, (float) $line->debit, (float) $line->credit])->all();
    }

    public function test_purchase_and_direct_receipts_post_once_with_separate_valuation_and_accounts(): void
    {
        [$business, $owner, $warehouse] = $this->tenant();
        $variant = $this->item($business);
        $supplier = Supplier::create(['business_id' => $business->id, 'name' => 'Supplier', 'approval_status' => 'Approved']);
        $purchaseData = [
            'request_key' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'cost' => 6.50]],
        ];
        $purchase = app(Purchases::class)->create($business, $purchaseData, $owner);
        $this->assertSame($purchase->id, app(Purchases::class)->create($business, $purchaseData, $owner)->id);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('stock_in_receipts', 0);

        $service = app(StockInService::class);
        $data = $this->data($warehouse, $variant, 'owner_contribution', 3, '8.00');
        $direct = $service->submit($business, $owner, $data);
        $this->assertSame('posted', $direct->posting_status);
        $this->assertSame($direct->id, $service->submit($business, $owner, $data)->id);
        $this->expectValidation(fn () => $service->submit($business, $owner, [...$data, 'note' => 'Changed after submission']), 'request_key');
        $this->expectValidation(fn () => $service->submit($business, $owner, [...$data, 'request_key' => (string) Str::uuid()]));
        $this->assertEquals(5, $variant->fresh()->stock);
        $this->assertEquals(7.40, $variant->fresh()->cost);
        $this->assertSame([['1300', 24.0, 0.0], ['3000', 0.0, 24.0]], $this->journalLines($business, $direct->id));

        $free = $service->submit($business, $owner, $this->data($warehouse, $variant, 'free_receipt', 5, '0.00'));
        $this->assertSame('posted', $free->posting_status);
        $this->assertSame([], $this->journalLines($business, $free->id));
        $this->assertEquals(10, $variant->fresh()->stock);
        $this->assertEquals(3.70, $variant->fresh()->cost);
        $this->assertDatabaseHas('warehouse_stocks', ['warehouse_id' => $warehouse->id, 'variant_id' => $variant->id, 'quantity' => 10]);
        $this->assertDatabaseHas('stock_movements', ['business_id' => $business->id, 'source_type' => 'stock_in', 'source_id' => $free->id, 'quantity' => 5, 'unit_cost' => 0]);
        $url = 'http://admin.'.$business->domain.'.'.config('saas.domain').'/inventory/stock-in';
        $this->actingAs($owner, 'business_admin')->get($url)
            ->assertOk()->assertViewHas('canViewReceipts', true)->assertSeeText($direct->reference);
        $this->post($url, [
            ...$this->data($warehouse, $variant, 'owner_contribution', 2, '6.50'),
            'purchase_id' => $purchase->id,
        ])->assertSessionHasErrors('purchase_id');
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('stock_in_receipts', 2);
        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertDatabaseCount('journals', 2);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_opening_is_per_item_and_warehouse_and_rejects_later_opening(): void
    {
        [$business, $owner, $main] = $this->tenant();
        $variant = $this->item($business);
        $outlet = Branch::create(['business_id' => $business->id, 'code' => 'OUTLET', 'name' => 'Outlet', 'approval_status' => 'Approved', 'is_active' => true]);
        $warehouse = Warehouse::create(['business_id' => $business->id, 'branch_id' => $outlet->id, 'code' => 'OUT-WH', 'name' => 'Outlet warehouse', 'approval_status' => 'Approved', 'is_active' => true]);
        $service = app(StockInService::class);
        $service->submit($business, $owner, $this->data($main, $variant, 'opening_balance', 1, '4.00'));

        request()->attributes->set('current_branch', $outlet);
        try {
            $service->submit($business, $owner, $this->data($main, $variant, 'owner_contribution', 2, '1.00'));
            $this->fail('The selected branch received stock into a different branch.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $doc = $service->submit($business, $owner, $this->data($warehouse, $variant, 'opening_balance', 2, '10.00'));
        $this->assertSame([['1300', 20.0, 0.0], ['3010', 0.0, 20.0]], $this->journalLines($business, $doc->id));
        $this->assertEquals(3, $variant->fresh()->stock);
        $this->assertEquals(8, $variant->fresh()->cost);
        $this->assertDatabaseHas('journals', ['source_type' => 'stock_in', 'source_id' => $doc->id, 'branch_id' => $outlet->id]);
        $this->assertDatabaseHas('stock_movements', ['source_type' => 'stock_in', 'source_id' => $doc->id, 'warehouse_id' => $warehouse->id, 'branch_id' => $outlet->id]);
        $this->expectValidation(fn () => $service->submit($business, $owner, $this->data($warehouse, $variant, 'opening_balance', 2, '10.00')));
        $legacy = $this->item($business, 'LEGACY');
        $legacy->update(['stock' => 3]); // Older imports may carry an unallocated aggregate balance.
        $this->expectValidation(fn () => $service->submit($business, $owner, $this->data($warehouse, $legacy, 'opening_balance', 3, '1.00')));
        $this->assertEquals(3, $legacy->fresh()->stock);
        $this->assertDatabaseCount('stock_in_receipts', 2);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_upgrade_adds_existing_basic_plan_access_and_respects_an_explicit_disabled_plan_menu(): void
    {
        [$business, $owner] = $this->tenant();
        $module = Module::where('slug', 'inventory')->firstOrFail();
        $menu = Menu::where('module_id', $module->id)->where('slug', 'stock-in')->firstOrFail();
        $restaurant = BusinessCategory::where('slug', 'restaurant')->firstOrFail();
        $restaurantPlan = app(BusinessSubscriptionService::class)->syncBasicPlan($restaurant);
        DB::table('subscription_plan_menus')->where('menu_id', $menu->id)
            ->where('subscription_plan_id', $restaurantPlan->id)->update(['is_enabled' => false]);

        // Simulate an existing retail subscription created before Stock In was included.
        DB::table('business_menus')->where('business_id', $business->id)->where('menu_id', $menu->id)->delete();
        DB::table('business_category_menus')->where('business_category_id', $business->category_id)->where('menu_id', $menu->id)->delete();
        DB::table('subscription_plan_menus')->where('business_category_id', $business->category_id)->where('menu_id', $menu->id)->delete();
        $visible = fn () => app(BusinessNavigation::class)->forBusiness($business, $owner)
            ->firstWhere('slug', 'inventory')->menus->contains('slug', 'stock-in');
        $this->assertFalse($visible());

        $upgrade = require database_path('migrations/2026_12_07_000003_register_inventory_stock_in_menu.php');
        $upgrade->up();
        $upgrade->up();
        $this->assertTrue($visible());
        $this->assertEquals(1, DB::table('subscription_plan_menus')->where('business_category_id', $business->category_id)
            ->where('menu_id', $menu->id)->count());
        $this->assertDatabaseHas('subscription_plan_menus', [
            'subscription_plan_id' => $restaurantPlan->id, 'menu_id' => $menu->id, 'is_enabled' => false,
        ]);
        $this->assertDatabaseCount('business_user_accesses', 0);
    }

    private function reviewer(Business $business): BusinessUser
    {
        $user = User::create(['name' => 'Reviewer', 'email' => 'receipt-reviewer@example.test', 'approval_status' => 'Approved']);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Receipt reviewer', 'is_owner' => false, 'approval_status' => 'Approved']);
        $reviewer = BusinessUser::create([
            'business_id' => $business->id, 'role_id' => $role->id, 'user_id' => $user->id, 'name' => $user->name,
            'email' => $user->email, 'password' => 'secret-secret', 'approval_status' => 'Approved',
        ]);
        $approval = Module::where('slug', 'approval')->firstOrFail();
        $pending = Menu::where('module_id', $approval->id)->where('slug', 'pending-approvals')->firstOrFail();
        BusinessUserAccess::create([
            'business_user_id' => $reviewer->id, 'module_id' => $approval->id, 'menu_id' => $pending->id,
            'can_view' => true, 'can_update' => true, 'approval_status' => 'Approved',
        ]);
        return $reviewer;
    }

    public function test_configured_approval_blocks_inventory_until_decision_and_denies_unauthorized_submission(): void
    {
        [$business, $owner, $warehouse] = $this->tenant();
        $variant = $this->item($business);
        $reviewer = $this->reviewer($business);
        $inventory = Module::where('slug', 'inventory')->firstOrFail();
        $menu = Menu::where('module_id', $inventory->id)->where('slug', 'stock-in')->firstOrFail();
        $workflow = ApprovalWorkflow::create([
            'business_id' => $business->id, 'module_id' => $inventory->id, 'menu_id' => $menu->id,
            'scope_key' => 'menu:'.$menu->id, 'name' => 'Stock In', 'is_enabled' => true,
        ]);
        $workflow->steps()->create(['business_id' => $business->id, 'step_order' => 1, 'approver_user_id' => $reviewer->id]);
        $service = app(StockInService::class);
        $engine = app(ApprovalEngine::class);
        $data = $this->data($warehouse, $variant, 'owner_contribution', 4, '2.50');
        $url = 'http://admin.'.$business->domain.'.'.config('saas.domain').'/inventory/stock-in';
        $this->actingAs($reviewer, 'business_admin')->post($url, $data)->assertForbidden();
        $this->assertDatabaseCount('stock_in_receipts', 0);

        $first = $service->submit($business, $owner, $data);
        $queue = ApprovalRequest::where('business_id', $business->id)->where('subject_table', 'stock_in_receipts')
            ->where('subject_id', (string) $first->id)->firstOrFail();
        $this->assertEquals($workflow->id, $queue->workflow_id);
        $this->assertSame('Pending', $first->approval_status);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('journals', 0);
        $engine->decide($business, $reviewer, $queue->id, 'Rejected', 'Receipt reference needs correction', 1);
        $this->assertSame('Rejected', $first->fresh()->approval_status);
        $this->assertSame('not_posted', $first->fresh()->posting_status);
        $this->assertEquals(0, $variant->fresh()->stock);

        $secondData = $this->data($warehouse, $variant, 'owner_contribution', 4, '2.50');
        $second = $service->submit($business, $owner, $secondData);
        $queue = ApprovalRequest::where('business_id', $business->id)->where('subject_table', 'stock_in_receipts')
            ->where('subject_id', (string) $second->id)->firstOrFail();
        $this->assertSame($second->id, $service->submit($business, $owner, $secondData)->id);
        $this->expectValidation(fn () => DB::transaction(fn () => app(Inventory::class)->move(
            $business, $variant, 4, 'stock_in', 2.50, 'stock_in', $second->id, '', $warehouse->id
        )), 'approval');
        $engine->decide($business, $reviewer, $queue->id, 'Approved', null, 1);
        $this->assertSame('posted', $second->fresh()->posting_status);
        $this->expectValidation(fn () => $engine->decide($business, $reviewer, $queue->id, 'Approved', null, 1));
        $this->assertEquals(4, $variant->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('journals', 1);
    }

    public function test_receipt_validation_and_posting_failures_roll_back_all_lines(): void
    {
        [$business, $owner, $warehouse] = $this->tenant();
        [, , $foreignWarehouse] = $this->tenant('other-shop');
        $variant = $this->item($business);
        $other = $this->item($business, 'FLOUR');
        $service = app(StockInService::class);
        $valid = $this->data($warehouse, $variant, 'owner_contribution', 2, '8.00');
        foreach ([
            ['type' => 'purchase'], ['purchase_order_id' => 1], ['purchase_id' => 1],
            ['type' => 'free_receipt'],
            ['items' => [$valid['items'][0], $valid['items'][0]]],
        ] as $invalid) {
            $this->expectValidation(fn () => $service->submit($business, $owner, array_replace($valid, $invalid)));
        }

        try {
            $service->submit($business, $owner, [...$valid, 'warehouse_id' => $foreignWarehouse->id]);
            $this->fail('Accepted a warehouse from another business.');
        } catch (ModelNotFoundException $failure) {
            $this->assertSame(Warehouse::class, $failure->getModel());
        }

        $other->product()->update(['approval_status' => 'Pending']);
        $this->expectValidation(fn () => $service->submit($business, $owner, $this->data($warehouse, $other, 'free_receipt', 1, '0.00')));
        $other->product()->update(['approval_status' => 'Approved']);

        app(Accounting::class)->ensure($business);
        $account = Account::where('business_id', $business->id)->where('code', '3000')->firstOrFail();
        $account->update(['is_active' => false]);
        $valid['items'][] = ['variant_id' => $other->id, 'quantity' => 3, 'unit_cost' => '2.75'];
        $this->expectValidation(fn () => $service->submit($business, $owner, $valid));
        $this->assertEquals(0, $variant->fresh()->stock);
        $this->assertEquals(0, $variant->fresh()->cost);
        $this->assertEquals(0, $other->fresh()->stock);
        $this->assertDatabaseCount('stock_in_receipts', 0);
        $this->assertDatabaseCount('stock_in_items', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('journals', 0);
    }
}

<?php

namespace Tests\Feature;

use App\Models\{Business, BusinessCategory, BusinessCategoryMenu, BusinessCategoryModule, BusinessCustomer,
    BusinessRole, BusinessUser, BusinessUserAccess, Menu, Module, User};
use App\Models\Configurations\{DiningArea, DiningTable, Product, Variant, Warehouse};
use App\Models\Public\Business\Admin\Configurations\Branch\Branch;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Sales\Returns\SaleReturn;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess, BranchRoutePolicy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** HTTP authorization, saved document values and absence of posting effects on print GETs. */
class SalesOrderPrintTest extends TestCase
{
    use RefreshDatabase;

    private const DOCUMENTS = ['invoice', 'challan', 'bill'];

    public function test_prints_use_escaped_saved_items_and_do_not_change_the_sale_or_ledgers(): void
    {
        [$business, $admin] = $this->tenant('print-documents');
        [$foreign] = $this->tenant('print-foreign-item');
        $order = $this->order($business);
        $item = $order->items()->sole();
        foreach ([
            ['name' => 'VOID ITEM MUST NOT PRINT', 'kitchen_status' => 'void'],
            ['name' => 'DELETED ITEM MUST NOT PRINT', 'deleted_at' => now()],
            ['name' => 'FOREIGN ITEM MUST NOT PRINT', 'business_id' => $foreign->id],
        ] as $changes) {
            $order->items()->create(array_replace($item->only([
                'business_id', 'variant_id', 'quantity', 'price', 'cost', 'line_total',
            ]), $changes));
        }
        $this->actingAs($admin, 'business_admin');
        $before = $this->postingSnapshot();

        foreach (self::DOCUMENTS as $document) {
            $response = $this->get($this->url($business, $order, $document))->assertOk()
                ->assertSee('data-order-document="'.$document.'"', false)
                ->assertSee($order->order_no)
                ->assertSee('Gift <strong>Box</strong>')->assertDontSee('Gift <strong>Box</strong>', false)
                ->assertSee('Buyer <script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)
                ->assertDontSee('VOID ITEM MUST NOT PRINT')->assertDontSee('DELETED ITEM MUST NOT PRINT')
                ->assertDontSee('FOREIGN ITEM MUST NOT PRINT')->assertDontSee('CURRENT CATALOG NAME')
                ->assertDontSee('99,999.99')
                ->assertViewHas('order', fn (Order $record) => $record->items->count() === 1
                    && (float) $record->items->first()->price === 125.25)
                ->assertViewHas('printMeta', fn (array $meta) => $meta['due'] === 214.0
                    && $meta['totalQuantity'] === 2.0 && !$meta['provisional']
                    && $meta['orderDate'] === '13 Dec 2026'
                    && $meta['branchName'] === 'Main Branch' && $meta['warehouseName'] === 'Main Warehouse')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            if ($document === 'challan') {
                foreach (['125.25', '250.50', '314.00', '214.00', 'Subtotal', 'Amount collected'] as $amount) {
                    $response->assertDontSee($amount);
                }
            } else {
                $response->assertSee('125.25')->assertSee('250.50')->assertSee('314.00')->assertSee('214.00');
            }
            $this->capture($document, $response);
        }
        // A reprint must be as read-only as the first copy.
        $this->get($this->url($business, $order, 'invoice'))->assertOk();
        $this->assertSame($before, $this->postingSnapshot());

        foreach (['orders' => 'all-orders-print', 'orders/details/'.$order->id => 'order-detail-print'] as $path => $capture) {
            $response = $this->get($this->base($business).'/sales/'.$path)->assertOk()
                ->assertSee('data-order-print', false);
            foreach (self::DOCUMENTS as $document) {
                $response->assertSee('/sales/orders/'.$order->id.'/print/'.$document, false);
            }
            $this->capture($capture, $response);
        }
    }

    public function test_tax_inclusive_orders_keep_the_saved_total_instead_of_adding_tax_again(): void
    {
        [$business, $admin] = $this->tenant('print-inclusive');
        // 250.50 - 10.50 + 50.00 = 290.00, with 24.00 tax already included.
        $order = $this->order($business, ['total' => 290]);
        $this->actingAs($admin, 'business_admin');
        foreach (['invoice', 'bill'] as $document) {
            $this->get($this->url($business, $order, $document))->assertOk()
                ->assertViewHas('order', fn (Order $record) => (float) $record->total === 290.0
                    && (float) $record->tax === 24.0)
                ->assertViewHas('printMeta', fn (array $meta) => $meta['due'] === 190.0)
                ->assertSee('290.00')->assertSee('24.00')->assertSee('190.00')->assertDontSee('314.00');
        }
    }

    public function test_foreign_and_deleted_orders_and_unknown_document_types_are_not_exposed(): void
    {
        [$business, $admin] = $this->tenant('print-owner');
        [$other] = $this->tenant('print-other');
        $foreign = $this->order($other);
        $deleted = $this->order($business, ['deleted_at' => now()]);
        $this->actingAs($admin, 'business_admin');
        foreach (self::DOCUMENTS as $document) {
            $this->get($this->url($business, $foreign, $document))->assertNotFound()->assertDontSee('Gift');
            $this->get($this->url($business, $deleted, $document))->assertNotFound()->assertDontSee('Gift');
        }
        $this->get($this->url($business, $deleted, 'unapproved-template'))->assertNotFound();
        $this->get($this->base($business).'/sales/orders/not-an-id/print/invoice')->assertNotFound();
    }

    public function test_prints_follow_the_selected_branch_and_cannot_grant_branch_membership(): void
    {
        [$business, $admin] = $this->tenant('print-branches');
        $branch = Branch::create(['business_id' => $business->id, 'code' => 'OUTLET', 'name' => 'North Outlet',
            'name_bn' => 'উত্তর শাখা', 'address' => 'North outlet address', 'phone' => '01911111111', 'approval_status' => 'Approved']);
        $warehouse = Warehouse::create(['business_id' => $business->id, 'branch_id' => $branch->id,
            'code' => 'NORTH-WH', 'name' => 'North Warehouse', 'is_active' => true, 'approval_status' => 'Approved']);
        $order = $this->order($business, ['branch_id' => $branch->id, 'warehouse_id' => $warehouse->id]);
        $this->assertSame('scoped', BranchRoutePolicy::classify('business.admin.sales.orders.print'));
        $this->actingAs($admin, 'business_admin');
        foreach (self::DOCUMENTS as $document) {
            $this->get($this->url($business, $order, $document))->assertNotFound();
        }
        $key = app(BranchAccess::class)->sessionKey($business, $admin);
        $this->withSession([$key => $branch->id]);
        foreach (self::DOCUMENTS as $document) {
            $this->get($this->url($business, $order, $document))->assertOk()
                ->assertViewHas('printMeta', fn (array $meta) => $meta['branchName'] === 'North Outlet'
                    && $meta['warehouseName'] === 'North Warehouse' && $meta['branchAddress'] === 'North outlet address');
        }
        [$staff] = $this->staff($business);
        $this->flushSession();
        $this->actingAs($staff, 'business_admin')
            ->withSession([app(BranchAccess::class)->sessionKey($business, $staff) => $branch->id]);
        foreach (self::DOCUMENTS as $document) {
            $this->get($this->url($business, $order, $document))->assertNotFound();
        }
    }

    public function test_print_requires_current_view_permission_and_cannot_bypass_subscription_access(): void
    {
        [$business, $admin] = $this->tenant('print-permissions');
        [$staff, $access] = $this->staff($business);
        $order = $this->order($business);
        $this->actingAs($staff, 'business_admin');
        foreach (self::DOCUMENTS as $document) {
            $this->get($this->url($business, $order, $document))->assertOk();
        }
        $access->update(['can_view' => false]);
        foreach (self::DOCUMENTS as $document) {
            $this->get($this->url($business, $order, $document))->assertForbidden()->assertDontSee($order->order_no);
        }
        $access->update(['can_view' => true]);
        $planId = DB::table('business_subscriptions')->where('business_id', $business->id)->value('plan_id');
        DB::table('subscription_plan_menus')->where('subscription_plan_id', $planId)
            ->where('menu_id', $access->menu_id)->update(['is_enabled' => false]);
        $this->flushSession();
        $this->actingAs($admin, 'business_admin');
        foreach (self::DOCUMENTS as $document) {
            $this->get($this->url($business, $order, $document))->assertForbidden()->assertDontSee($order->order_no);
        }
    }

    public function test_customer_authentication_does_not_grant_admin_print_access(): void
    {
        [$business] = $this->tenant('print-guard');
        $customer = BusinessCustomer::create(['business_id' => $business->id, 'user_id' => $business->owner_id,
            'name' => 'Buyer', 'email' => 'print-customer@example.test', 'approval_status' => 'Approved']);
        $order = $this->order($business, ['customer_id' => $customer->id]);
        $this->actingAs($customer, 'business_customer');
        foreach (self::DOCUMENTS as $document) {
            $this->getJson($this->url($business, $order, $document))->assertUnauthorized()->assertDontSee($order->order_no);
        }
        $this->get($this->url($business, $order, 'invoice'))->assertRedirect($this->base($business).'/login');
    }

    public function test_pending_and_cancelled_documents_are_marked_and_cancellation_has_no_due(): void
    {
        [$business, $admin] = $this->tenant('print-states');
        $draft = $this->order($business, ['status' => 'draft', 'posting_status' => 'not_posted',
            'approval_status' => 'Pending', 'approval_input' => '{}', 'paid' => 0]);
        $cancelled = $this->order($business, ['order_no' => 'SO-CANCELLED', 'status' => 'cancelled',
            'posting_status' => 'reversed', 'paid' => 0]);
        $this->actingAs($admin, 'business_admin');
        foreach (self::DOCUMENTS as $document) {
            $response = $this->get($this->url($business, $draft, $document))->assertOk()
                ->assertViewHas('printMeta', fn (array $meta) => $meta['provisional'] && !$meta['cancelled']
                    && $meta['statusLabel'] === 'Pending approval' && $meta['statusMessage'] !== '')
                ->assertSee('Pending approval')->assertSee('Provisional copy');
            $this->capture($document.'-pending', $response);
            $response = $this->get($this->url($business, $cancelled, $document))->assertOk()
                ->assertViewHas('printMeta', fn (array $meta) => $meta['cancelled'] && !$meta['provisional']
                    && $meta['due'] === 0.0 && $meta['creditBalance'] === 0.0)
                ->assertSee('Cancelled');
            $this->capture($document.'-cancelled', $response);
        }
    }

    public function test_return_quantities_and_refunds_keep_original_order_location_and_posting_scope(): void
    {
        [$business, $admin] = $this->tenant('print-returns');
        [$foreign] = $this->tenant('print-return-foreign');
        $order = $this->order($business, ['paid' => 314, 'credited' => 132]);
        $order->items()->sole()->update(['returned_quantity' => 1]);
        $values = ['business_id' => $business->id, 'order_id' => $order->id, 'branch_id' => $order->branch_id,
            'warehouse_id' => $order->warehouse_id, 'amount' => 132, 'refunded' => 50,
            'approval_status' => 'Approved', 'posting_status' => 'posted'];
        SaleReturn::create($values);
        foreach ([
            ['approval_status' => 'Pending', 'posting_status' => 'not_posted', 'refunded' => 90],
            ['approval_status' => 'Pending', 'posting_status' => null, 'refunded' => 91],
            ['posting_status' => 'reversed', 'refunded' => 92],
            ['deleted_at' => now(), 'refunded' => 93],
            ['business_id' => $foreign->id, 'refunded' => 94],
            ['branch_id' => app(BranchAccess::class)->ensureDefault($foreign)->id, 'refunded' => 95],
            ['warehouse_id' => Warehouse::where('business_id', $foreign->id)->value('id'), 'refunded' => 96],
        ] as $changes) {
            SaleReturn::create(array_replace($values, $changes));
        }
        $this->actingAs($admin, 'business_admin');
        $before = $this->postingSnapshot();
        foreach (self::DOCUMENTS as $document) {
            $response = $this->get($this->url($business, $order, $document))->assertOk()
                ->assertViewHas('order', fn (Order $record) => (float) $record->items->sole()->quantity === 2.0
                    && (float) $record->items->sole()->returned_quantity === 1.0)
                ->assertViewHas('printMeta', fn (array $meta) => $meta['returnedQuantity'] === 1.0
                    && $meta['refunded'] === 50.0 && $meta['due'] === 0.0 && $meta['creditBalance'] === 82.0)
                ->assertSee('Partially returned');
            if ($document === 'challan') {
                $response->assertDontSee('132.00')->assertDontSee('50.00')->assertDontSee('82.00');
            } else {
                $response->assertSee('132.00')->assertSee('50.00')->assertSee('82.00');
            }
            $this->capture($document.'-returned', $response);
        }
        $this->assertSame($before, $this->postingSnapshot());
        // Older approved returns have no posting marker; their settled refund is still real.
        SaleReturn::create(array_replace($values, ['posting_status' => null, 'refunded' => 10]));
        $this->get($this->url($business, $order, 'invoice'))->assertOk()
            ->assertViewHas('printMeta', fn (array $meta) => $meta['refunded'] === 60.0 && $meta['creditBalance'] === 72.0);
        $order->update(['status' => 'returned']);
        $this->get($this->url($business, $order, 'challan'))->assertOk()
            ->assertViewHas('printMeta', fn (array $meta) => $meta['statusLabel'] === 'Returned');
    }

    public function test_restaurant_bill_keeps_table_guests_modifiers_tendered_and_change_with_scoped_table_names(): void
    {
        [$business, $admin] = $this->tenant('print-restaurant');
        [$foreign] = $this->tenant('print-restaurant-foreign');
        $area = DiningArea::create(['business_id' => $business->id, 'name' => 'Main dining room']);
        $table = DiningTable::create(['business_id' => $business->id, 'dining_area_id' => $area->id,
            'name' => 'Table R-04', 'capacity' => 4]);
        $foreignArea = DiningArea::create(['business_id' => $foreign->id, 'name' => 'Other business room']);
        $foreignTable = DiningTable::create(['business_id' => $foreign->id, 'dining_area_id' => $foreignArea->id,
            'name' => 'FOREIGN TABLE MUST NOT PRINT', 'capacity' => 4]);
        $outlet = Branch::create(['business_id' => $business->id, 'code' => 'DINING-OUTLET',
            'name' => 'Other outlet', 'approval_status' => 'Approved']);
        $outletArea = DiningArea::create(['business_id' => $business->id, 'branch_id' => $outlet->id,
            'name' => 'Other branch room']);
        $outletTable = DiningTable::create(['business_id' => $business->id, 'dining_area_id' => $outletArea->id,
            'name' => 'OTHER BRANCH TABLE MUST NOT PRINT', 'capacity' => 4]);
        $order = $this->order($business, ['order_type' => 'restaurant', 'service_type' => 'dine_in',
            'dining_table_id' => $table->id, 'guest_count' => 3, 'shipping' => 0, 'total' => 264, 'paid' => 264,
            'restaurant_tendered' => 300, 'restaurant_change' => 36]);
        $order->items()->sole()->update(['name' => 'Coffee and cake',
            'modifier_snapshot' => [['name' => 'Extra cream', 'name_bn' => 'অতিরিক্ত ক্রিম']]]);
        $this->actingAs($admin, 'business_admin');
        $response = $this->get($this->url($business, $order, 'bill'))->assertOk()
            ->assertViewHas('printMeta', fn (array $meta) => $meta['restaurantTableName'] === 'Table R-04'
                && $meta['guestCount'] === 3 && $meta['due'] === 0.0)
            ->assertViewHas('order', fn (Order $record) => (float) $record->restaurant_tendered === 300.0
                && (float) $record->restaurant_change === 36.0)
            ->assertSee('Table R-04')->assertSee('Guests')->assertSee('Extra cream')
            ->assertSee('Tendered')->assertSee('300.00')->assertSee('Change')->assertSee('36.00');
        $this->capture('bill-restaurant', $response);
        $table->delete();
        $this->get($this->url($business, $order, 'bill'))->assertOk()->assertSee('Table R-04');
        foreach ([$foreignTable, $outletTable] as $outsideTable) {
            // An invalid stored relationship must never reveal another business/branch's table.
            $order->update(['dining_table_id' => $outsideTable->id]);
            $this->get($this->url($business, $order, 'bill'))->assertOk()
                ->assertViewHas('printMeta', fn (array $meta) => $meta['restaurantTableName'] === null
                    && $meta['guestCount'] === 3)
                ->assertDontSee($outsideTable->name);
        }
    }

    public function test_bill_width_bangla_and_long_order_documents_render(): void
    {
        [$business, $admin] = $this->tenant('print-layout');
        $order = $this->order($business);
        $this->actingAs($admin, 'business_admin');
        foreach ([80, 58] as $width) {
            $response = $this->get($this->url($business, $order, 'bill').'?paper='.$width)->assertOk()
                ->assertViewHas('paperWidth', $width)->assertSee('data-paper-width="'.$width.'"', false);
            $this->capture('bill-'.$width, $response);
        }
        foreach (['?paper=invalid', '?paper=100', '?paper[]=80'] as $query) {
            $this->getJson($this->url($business, $order, 'bill').$query)->assertUnprocessable()->assertJsonValidationErrors('paper');
        }
        $this->withSession(['portal_lang' => 'bn']);
        foreach (self::DOCUMENTS as $document) {
            $response = $this->get($this->url($business, $order, $document))->assertOk()->assertSee('প্রিন্ট করুন')
                ->assertViewHas('printMeta', fn (array $meta) => $meta['channelLabel'] === 'অ্যাডমিন');
            $this->capture($document.'-bn', $response);
        }
        $this->withSession(['portal_lang' => 'en']);
        $first = $order->items()->sole();
        for ($number = 2; $number <= 30; $number++) {
            $order->items()->create(array_replace($first->only([
                'business_id', 'variant_id', 'quantity', 'price', 'cost', 'line_total',
            ]), ['name' => 'Print line '.$number.' — Long gift description / উপহার বাক্স',
                'modifier_snapshot' => [['name' => 'Extra wrapping', 'name_bn' => 'অতিরিক্ত মোড়ক']]]));
        }
        $order->update(['subtotal' => 7515, 'discount' => 0, 'tax' => 0, 'shipping' => 50, 'total' => 7565]);
        foreach (self::DOCUMENTS as $document) {
            $response = $this->get($this->url($business, $order, $document))->assertOk()->assertSee('Print line 30')
                ->assertViewHas('order', fn (Order $record) => $record->items->count() === 30);
            $this->capture($document.'-long', $response);
        }
    }

    private function tenant(string $domain): array
    {
        $owner = User::create(['name' => 'Print Manager', 'email' => $domain.'@example.test', 'approval_status' => 'Approved']);
        $category = BusinessCategory::create(['name' => 'Print Retail', 'slug' => $domain, 'approval_status' => 'Approved']);
        $business = Business::create(['owner_id' => $owner->id, 'category_id' => $category->id,
            'name' => 'Print Studio', 'domain' => $domain, 'address' => 'Store address, Dhaka',
            'phone' => '01700000000', 'email' => 'orders@example.test', 'approval_status' => 'Approved']);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Owner', 'is_owner' => true, 'approval_status' => 'Approved']);
        $admin = BusinessUser::create(['business_id' => $business->id, 'user_id' => $owner->id, 'role_id' => $role->id,
            'name' => 'Print Manager', 'email' => $owner->email, 'password' => 'test-only-password', 'approval_status' => 'Approved']);
        $module = Module::firstOrCreate(['slug' => 'sales'], ['name' => 'Sales', 'approval_status' => 'Approved']);
        $menu = Menu::firstOrCreate(['module_id' => $module->id, 'slug' => 'orders'], ['name' => 'All Orders', 'approval_status' => 'Approved']);
        BusinessCategoryModule::create(['business_category_id' => $category->id, 'module_id' => $module->id, 'approval_status' => 'Approved']);
        BusinessCategoryMenu::create(['business_category_id' => $category->id, 'menu_id' => $menu->id, 'approval_status' => 'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        Warehouse::where('business_id', $business->id)->where('code', 'MAIN')->firstOrFail()->update(['name' => 'Main Warehouse']);

        return [$business, $admin];
    }

    private function staff(Business $business): array
    {
        $user = User::create(['name' => 'Print Clerk', 'email' => 'clerk-'.$business->domain.'@example.test', 'approval_status' => 'Approved']);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Clerk', 'is_owner' => false, 'approval_status' => 'Approved']);
        $staff = BusinessUser::create(['business_id' => $business->id, 'user_id' => $user->id, 'role_id' => $role->id,
            'name' => $user->name, 'email' => $user->email, 'password' => 'test-only-password', 'approval_status' => 'Approved']);
        $module = Module::where('slug', 'sales')->firstOrFail();
        $menu = Menu::where('module_id', $module->id)->where('slug', 'orders')->firstOrFail();
        $access = BusinessUserAccess::create(['business_user_id' => $staff->id, 'module_id' => $module->id,
            'menu_id' => $menu->id, 'can_view' => true, 'can_create' => false, 'can_update' => false,
            'can_delete' => false, 'approval_status' => 'Approved']);

        return [$staff, $access];
    }

    private function order(Business $business, array $changes = []): Order
    {
        $product = Product::create(['business_id' => $business->id, 'name' => 'CURRENT CATALOG NAME',
            'sku' => 'PRINT-'.Order::count(), 'price' => 99999.99, 'cost' => 60, 'track_stock' => false, 'approval_status' => 'Approved']);
        $variant = Variant::create(['business_id' => $business->id, 'product_id' => $product->id,
            'sku' => $product->sku.'-1', 'price' => 99999.99, 'cost' => 60, 'stock' => 7, 'approval_status' => 'Approved']);
        $warehouse = Warehouse::where('business_id', $business->id)->where('code', 'MAIN')->firstOrFail();
        $order = Order::create(array_replace([
            'business_id' => $business->id, 'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id,
            'order_no' => 'SO-PRINT-001', 'channel' => 'admin', 'order_type' => 'standard', 'service_type' => 'delivery',
            'customer_name' => 'Buyer <script>alert(1)</script>', 'customer_phone' => '01800000000',
            'customer_address' => "House 12, Road 4\nDhaka", 'customer_email' => 'buyer@example.test',
            'subtotal' => 250.50, 'discount' => 10.50, 'tax' => 24, 'shipping' => 50, 'total' => 314, 'paid' => 100,
            'status' => 'confirmed', 'approval_status' => 'Approved', 'posting_status' => 'posted',
            'business_date' => '2026-12-13', 'created_at' => '2026-12-14 10:20:30',
            'courier_name' => 'Demo Courier', 'tracking_number' => 'TRACK-PRINT-001',
            'delivery_instructions' => 'Call before arriving.',
        ], $changes));
        $order->items()->create(['business_id' => $business->id, 'variant_id' => $variant->id,
            'name' => 'Gift <strong>Box</strong>', 'quantity' => 2, 'price' => 125.25, 'cost' => 60, 'line_total' => 250.50,
            'modifier_snapshot' => [['name' => 'Gift wrap', 'name_bn' => 'উপহারের মোড়ক']], 'approval_status' => 'Approved']);

        return $order;
    }

    private function base(Business $business): string
    {
        return 'http://admin.'.$business->domain.'.saas.test';
    }

    private function url(Business $business, Order $order, string $document): string
    {
        return $this->base($business).'/sales/orders/'.$order->id.'/print/'.$document;
    }

    private function postingSnapshot(): array
    {
        $snapshot = [];
        foreach (['orders', 'order_items', 'returns', 'payments', 'journals', 'journal_lines',
            'stock_movements', 'warehouse_stocks', 'variants'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }

        return $snapshot;
    }

    private function capture(string $name, TestResponse $response): void
    {
        if ($directory = getenv('ORDER_PRINT_PREVIEW_DIR')) {
            if (!is_dir($directory)) mkdir($directory, 0755, true);
            file_put_contents($directory.'/'.$name.'.html', $response->getContent());
        }
    }
}

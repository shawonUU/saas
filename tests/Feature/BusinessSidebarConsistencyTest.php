<?php

namespace Tests\Feature;

use App\Models\{Business, BusinessCategory, BusinessRole, BusinessSubscription, BusinessUser, BusinessUserAccess, ChildMenu, Menu, Module, User};
use App\Models\Configurations\{Product, Variant, Warehouse};
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\BusinessSubscriptionService;
use Database\Seeders\ModuleMenuSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Real page families must keep one authorized navigation tree without posting transactions. */
class BusinessSidebarConsistencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModuleMenuSeeder::class);
    }

    public function test_retail_pages_keep_the_same_allowed_sidebar_and_current_location_in_both_languages(): void
    {
        [$business, $owner] = $this->tenant('sidebar-store');
        $this->actingAs($owner, 'business_admin');
        $pages = [
            'dashboard' => '/dashboard',
            'generic-feature' => '/inventory/movements/stock-count',
            'customers' => '/configurations/customers',
            'users' => '/authorization/users',
            'roles' => '/authorization/roles',
            'stock-in' => '/inventory/stock-in',
            'po-receive' => '/inventory/po-receive',
            'create-order' => '/sales/create-order',
            'all-orders' => '/sales/orders',
            'online-orders' => '/sales/online-orders',
            'returns' => '/sales/returns',
            'subscription' => '/settings/subscription',
            'workflows' => '/approval/approval-workflows',
            'pending-approvals' => '/approval/pending-approvals',
            'customer-requests' => '/ecommerce/online-orders/return-requests',
            'deliveries' => '/logistics/delivery/delivery-list',
            'retail-pos' => '/sales/retail-pos',
        ];
        $this->assertPages($business, $pages, 'retail');
    }

    public function test_restaurant_pos_and_kitchen_keep_the_same_sidebar_as_their_dashboard(): void
    {
        [$business, $owner] = $this->tenant('sidebar-restaurant', 'restaurant');
        $this->actingAs($owner, 'business_admin');
        $this->assertPages($business, [
            'dashboard' => '/dashboard',
            'kitchen' => '/restaurant/kitchen-display/kitchen-tickets',
            'restaurant-pos' => '/sales/restaurant-pos',
        ], 'restaurant');
    }

    public function test_sidebar_rechecks_staff_permissions_and_does_not_inherit_the_owners_tree(): void
    {
        [$business, $owner] = $this->tenant('sidebar-permissions');
        $this->actingAs($owner, 'business_admin')->get($this->url($business, '/dashboard'))->assertOk();
        [$staff, $grants] = $this->staff($business, [['sales', 'orders'], ['configurations', 'customers']]);
        $this->flushSession();
        $this->actingAs($staff, 'business_admin');
        $expected = ['/configurations/customers', '/dashboard', '/sales/orders'];
        foreach (['/dashboard', '/sales/orders', '/configurations/customers'] as $path) {
            $response = $this->get($this->url($business, $path))->assertOk();
            $this->assertSame($expected, $this->navigationPaths($response), $path);
            $this->assertCurrent($response, $path);
        }
        $this->get($this->url($business, '/settings/subscription'))->assertForbidden();
        $this->get($this->url($business, '/inventory/stock-in'))->assertForbidden();

        $grants[0]->update(['is_active' => false]);
        $response = $this->get($this->url($business, '/dashboard'))->assertOk();
        $this->assertSame(['/configurations/customers', '/dashboard'], $this->navigationPaths($response));
        $this->get($this->url($business, '/sales/orders'))->assertForbidden();
    }

    public function test_expired_subscription_leaves_only_authorized_billing_navigation(): void
    {
        [$business, $owner] = $this->tenant('sidebar-expired');
        BusinessSubscription::where('business_id', $business->id)->update(['ends_at' => now()->subDay()]);
        $this->actingAs($owner, 'business_admin');
        foreach (['/dashboard', '/settings/subscription'] as $path) {
            $response = $this->get($this->url($business, $path))->assertOk();
            $this->assertSame(['/dashboard', '/settings/subscription'], $this->navigationPaths($response));
            $this->assertCurrent($response, $path);
        }
        $this->get($this->url($business, '/sales/orders'))->assertForbidden();

        [$staff] = $this->staff($business, [['sales', 'orders']]);
        $this->flushSession();
        $this->actingAs($staff, 'business_admin');
        $response = $this->get($this->url($business, '/dashboard'))->assertOk();
        $this->assertSame(['/dashboard'], $this->navigationPaths($response));
        $this->get($this->url($business, '/settings/subscription'))->assertForbidden();
    }

    public function test_legacy_order_and_fulfillment_locations_highlight_only_an_authorized_destination(): void
    {
        [$business, $owner] = $this->tenant('sidebar-legacy');
        $destinations = [
            '/ecommerce/online-orders/online-order-list' => '/sales/online-orders',
            '/ecommerce/online-orders/fulfillment' => '/logistics/delivery/delivery-list',
        ];
        $this->actingAs($owner, 'business_admin');
        foreach ($destinations as $legacy => $canonical) {
            $response = $this->get($this->url($business, $legacy))->assertOk();
            $paths = $this->navigationPaths($response);
            $this->assertNotContains($legacy, $paths);
            $this->assertContains($canonical, $paths);
            $this->assertCurrent($response, $canonical);
        }

        [$staff] = $this->staff($business, [
            ['ecommerce', 'online-orders', 'online-order-list'],
            ['ecommerce', 'online-orders', 'fulfillment'],
        ]);
        $this->flushSession();
        $this->actingAs($staff, 'business_admin');
        foreach ($destinations as $legacy => $canonical) {
            $response = $this->get($this->url($business, $legacy))->assertOk();
            $paths = $this->navigationPaths($response);
            $this->assertContains($legacy, $paths);
            $this->assertNotContains($canonical, $paths);
            $this->assertCurrent($response, $legacy);
            $this->get($this->url($business, $canonical))->assertForbidden();
        }
    }

    public function test_authentication_and_print_documents_remain_sidebar_free_and_read_only(): void
    {
        [$business, $owner] = $this->tenant('sidebar-documents');
        $warehouse = Warehouse::where('business_id', $business->id)->where('code', 'MAIN')->firstOrFail();
        $product = Product::create(['business_id' => $business->id, 'name' => 'Sample product',
            'sku' => 'SIDEBAR-SAMPLE', 'price' => 120, 'cost' => 80, 'track_stock' => false,
            'approval_status' => 'Approved']);
        $variant = Variant::create(['business_id' => $business->id, 'product_id' => $product->id,
            'sku' => 'SIDEBAR-SAMPLE-1', 'price' => 120, 'cost' => 80, 'approval_status' => 'Approved']);
        $order = Order::create(['business_id' => $business->id, 'branch_id' => $warehouse->branch_id,
            'warehouse_id' => $warehouse->id, 'order_no' => 'SO-SIDEBAR-001', 'channel' => 'admin',
            'order_type' => 'standard', 'service_type' => 'delivery', 'customer_name' => 'Example buyer',
            'subtotal' => 120, 'total' => 120, 'paid' => 0, 'status' => 'confirmed',
            'posting_status' => 'posted', 'approval_status' => 'Approved']);
        $order->items()->create(['business_id' => $business->id, 'variant_id' => $variant->id,
            'name' => 'Sample product', 'quantity' => 1, 'price' => 120, 'cost' => 80,
            'line_total' => 120, 'approval_status' => 'Approved']);
        $before = $this->postingSnapshot();
        $this->actingAs($owner, 'business_admin');
        foreach (['invoice', 'challan', 'bill'] as $document) {
            $response = $this->get($this->url($business, '/sales/orders/'.$order->id.'/print/'.$document))->assertOk();
            $this->assertCount(0, $this->xpath($response)->query('//*[@id="ws-sidebar-navigation"]'));
        }
        Auth::guard('business_admin')->logout();
        $this->flushSession();
        $response = $this->get($this->url($business, '/login'))->assertOk();
        $this->assertCount(0, $this->xpath($response)->query('//*[@id="ws-sidebar-navigation"]'));
        $this->assertSame($before, $this->postingSnapshot());
    }

    private function assertPages(Business $business, array $pages, string $family): void
    {
        $expected = null;
        $before = $this->postingSnapshot();
        foreach (['en', 'bn'] as $locale) {
            $this->withSession(['portal_lang' => $locale]);
            foreach ($pages as $name => $path) {
                $response = $this->get($this->url($business, $path))->assertOk();
                $paths = $this->navigationPaths($response);
                $expected ??= $paths;
                $this->assertSame($expected, $paths, $family.' '.$locale.' '.$path);
                $this->assertCurrent($response, $path);
                $this->capture($family.'-'.$name.'-'.$locale, $response, $this->url($business, $path), $locale);
            }
        }
        $this->assertSame($before, $this->postingSnapshot(), 'Navigation GETs must not post or edit transactions.');
    }

    private function navigationPaths(TestResponse $response): array
    {
        $xpath = $this->xpath($response);
        $this->assertCount(1, $xpath->query('//*[@id="ws-sidebar-navigation"]'), 'Exactly one shared sidebar must render.');
        $paths = [];
        foreach ($xpath->query('//*[@id="ws-sidebar-navigation"]//nav//a[@href]') as $anchor) {
            $paths[] = parse_url($anchor->getAttribute('href'), PHP_URL_PATH);
        }
        $paths = array_values(array_unique($paths));
        sort($paths);
        $this->assertNotEmpty($paths, 'Dashboard navigation remains available.');

        return $paths;
    }

    private function assertCurrent(TestResponse $response, string $path): void
    {
        $links = $this->xpath($response)->query('//*[@id="ws-sidebar-navigation"]//a[@aria-current="page"]');
        $this->assertCount(1, $links, 'Exactly one sidebar page is current: '.$path);
        $this->assertSame($path, parse_url($links->item(0)->getAttribute('href'), PHP_URL_PATH));
    }

    private function xpath(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    private function tenant(string $domain, string $category = 'retail'): array
    {
        $identity = User::create(['name' => 'Example Owner', 'email' => $domain.'@example.test', 'approval_status' => 'Approved']);
        $business = Business::create(['owner_id' => $identity->id,
            'category_id' => BusinessCategory::where('slug', $category)->value('id'),
            'name' => $category === 'restaurant' ? 'Example Kitchen' : 'Example Store',
            'domain' => $domain, 'approval_status' => 'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Owner', 'is_owner' => true,
            'approval_status' => 'Approved']);
        $owner = BusinessUser::create(['business_id' => $business->id, 'user_id' => $identity->id,
            'role_id' => $role->id, 'name' => $identity->name, 'email' => $identity->email,
            'password' => 'test-only-sidebar-password', 'approval_status' => 'Approved']);

        return [$business, $owner];
    }

    private function staff(Business $business, array $menus): array
    {
        $identity = User::create(['name' => 'Example Clerk', 'email' => 'clerk-'.$business->domain.'@example.test', 'approval_status' => 'Approved']);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Clerk', 'is_owner' => false, 'approval_status' => 'Approved']);
        $staff = BusinessUser::create(['business_id' => $business->id, 'user_id' => $identity->id,
            'role_id' => $role->id, 'name' => $identity->name, 'email' => $identity->email,
            'password' => 'test-only-sidebar-password', 'approval_status' => 'Approved']);
        $grants = [];
        foreach ($menus as $grant) {
            [$moduleSlug, $menuSlug] = $grant;
            $module = Module::where('slug', $moduleSlug)->firstOrFail();
            $menu = Menu::where('module_id', $module->id)->where('slug', $menuSlug)->firstOrFail();
            $child = isset($grant[2]) ? ChildMenu::where('menu_id', $menu->id)->where('slug', $grant[2])->firstOrFail() : null;
            $grants[] = BusinessUserAccess::create(['business_user_id' => $staff->id,
                'module_id' => $module->id, 'menu_id' => $menu->id, 'child_menu_id' => $child?->id, 'can_view' => true,
                'is_active' => true, 'approval_status' => 'Approved']);
        }

        return [$staff, $grants];
    }

    private function postingSnapshot(): array
    {
        $snapshot = [];
        foreach (['orders', 'order_items', 'purchases', 'purchase_items', 'returns', 'payments', 'journals',
            'journal_lines', 'stock_movements', 'warehouse_stocks', 'variants', 'subscription_payments'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }

        return $snapshot;
    }

    private function url(Business $business, string $path): string
    {
        return 'http://admin.'.$business->domain.'.saas.test'.$path;
    }

    private function capture(string $name, TestResponse $response, string $url, string $locale): void
    {
        if (!$directory = getenv('SIDEBAR_UI_CAPTURE_DIR')) return;
        if (!is_dir($directory)) mkdir($directory, 0755, true);
        file_put_contents($directory.'/'.$name.'.html', $response->getContent());
        file_put_contents($directory.'/'.$name.'.json', json_encode(compact('url', 'locale'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

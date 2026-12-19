<?php

namespace Tests\Feature;

use App\Models\{Business, BusinessCategory, BusinessCategoryMenu, BusinessRole, BusinessUser, Menu, Module, User};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Sales\Quotations\Quotation;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalScopeResolver;
use App\Services\Public\Business\Admin\Sales\Quotations\QuotationAvailability;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApprovalCoverageClassificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModuleMenuSeeder::class);
    }

    private function tenant(): array
    {
        $identity = User::create(['name' => 'Coverage Owner', 'email' => 'coverage@example.test', 'approval_status' => 'Approved']);
        $business = Business::create(['owner_id' => $identity->id, 'category_id' => BusinessCategory::where('slug', 'retail')->value('id'),
            'name' => 'Coverage Store', 'domain' => 'coverage-store', 'approval_status' => 'Approved']);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Owner', 'is_owner' => true, 'approval_status' => 'Approved']);
        $owner = BusinessUser::create(['business_id' => $business->id, 'user_id' => $identity->id, 'role_id' => $role->id,
            'name' => $identity->name, 'email' => $identity->email, 'password' => 'test-only-password', 'approval_status' => 'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        return [$business, $owner];
    }

    private function quotationMenu(array $attributes = []): Menu
    {
        return Menu::create(['module_id' => Module::where('slug', 'sales')->value('id'), 'slug' => 'quotations', 'name' => 'Quotations',
            'is_active' => true, 'approval_status' => 'Approved', ...$attributes]);
    }

    private function quotation(Business $business): Quotation
    {
        return Quotation::create(['business_id' => $business->id, 'quote_no' => 'QT-COVERAGE', 'customer_name' => 'Existing customer',
            'status' => 'open', 'total' => 120, 'approval_status' => 'Approved']);
    }

    private function assertNoPosting(Quotation $quotation): void
    {
        $this->assertDatabaseCount('quotations', 1);
        $this->assertSame('open', $quotation->fresh()->status);
        $this->assertNull($quotation->fresh()->order_id);
        foreach (['quotation_items', 'orders', 'order_items', 'stock_movements', 'journals', 'payments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_strict_coverage_reports_disabled_quotation_writes_without_treating_them_as_non_posting(): void
    {
        $this->artisan('approval:coverage', ['--strict' => true])
            ->expectsOutput('Disabled feature write routes: 2')
            ->expectsOutput('UNMAPPED write routes: 0')
            ->expectsOutputToContain('DISABLED: POST business.admin.sales.quotations.store')
            ->expectsOutputToContain('DISABLED: POST business.admin.sales.quotations.convert')
            ->assertExitCode(0);
        $resolver = app(ApprovalScopeResolver::class);
        $this->assertSame('create', $resolver->action('business.admin.sales.quotations.store', 'POST'));
        $this->assertSame('update', $resolver->action('business.admin.sales.quotations.convert', 'POST'));
    }

    public function test_missing_inactive_unapproved_and_deleted_quotation_scopes_refuse_all_writes(): void
    {
        [$business, $owner] = $this->tenant();
        $quotation = $this->quotation($business);
        $this->actingAs($owner, 'business_admin');
        $blocked = function () use ($business, $quotation): void {
            $this->assertFalse(QuotationAvailability::available());
            $this->postJson(route('business.admin.sales.quotations.store', ['business' => $business->domain]), [])
                ->assertForbidden();
            $this->postJson(route('business.admin.sales.quotations.convert', ['business' => $business->domain, 'record' => $quotation->id]))
                ->assertForbidden();
            $this->assertNoPosting($quotation);
        };
        $blocked();
        $menu = $this->quotationMenu(['is_active' => false]);
        $blocked();
        $menu->update(['is_active' => true, 'approval_status' => 'Pending']);
        $blocked();
        $menu->update(['approval_status' => 'Approved']);
        $menu->delete();
        $blocked();
        $menu->restore();
        Module::where('slug', 'sales')->firstOrFail()->delete();
        $blocked();
    }

    public function test_active_legacy_quotation_scope_is_scanned_and_conversion_cannot_bypass_sales_approval(): void
    {
        $menu = $this->quotationMenu();
        BusinessCategoryMenu::create(['business_category_id' => BusinessCategory::where('slug', 'retail')->value('id'),
            'menu_id' => $menu->id, 'approval_status' => 'Approved']);
        foreach (['store', 'convert'] as $action) {
            $route = Route::getRoutes()->getByName('business.admin.sales.quotations.'.$action);
            $this->assertNull(QuotationAvailability::disabledReason($route));
            $request = Request::create('http://localhost/sales/quotations', 'POST');
            $request->setRouteResolver(fn () => $route);
            $this->assertSame($menu->id, app(ApprovalScopeResolver::class)->forRequest($request)['menu_id']);
        }
        $this->artisan('approval:coverage', ['--strict' => true, '--document-only' => true])
            ->expectsOutput('Disabled feature write routes: 0')
            ->expectsOutput('UNMAPPED write routes: 0')
            ->expectsOutput('REVIEW: POST business.admin.sales.quotations.convert')
            ->expectsOutput('REVIEW: POST business.admin.sales.quotations.store')
            ->assertExitCode(1);
        [$business, $owner] = $this->tenant();
        $quotation = $this->quotation($business);
        $orders = Menu::where('module_id', $menu->module_id)->where('slug', 'orders')->sole();
        ApprovalWorkflow::create(['business_id' => $business->id, 'module_id' => $menu->module_id, 'menu_id' => $orders->id,
            'scope_key' => 'menu:'.$orders->id, 'name' => 'Sales approval', 'is_enabled' => true]);
        $this->actingAs($owner, 'business_admin');
        $this->postJson(route('business.admin.sales.quotations.convert', ['business' => $business->domain, 'record' => $quotation->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->assertNoPosting($quotation);
    }

    public function test_unknown_writes_and_custom_handlers_are_never_hidden_by_disabled_feature_classification(): void
    {
        Route::post('/coverage/unknown', fn () => response()->noContent())->name('business.admin.sales.unknown.store');
        $this->artisan('approval:coverage', ['--strict' => true])
            ->expectsOutput('UNMAPPED write routes: 1')
            ->expectsOutput('UNMAPPED: POST business.admin.sales.unknown.store')->assertExitCode(1);
        $route = Route::getRoutes()->getByName('business.admin.sales.quotations.store');
        $route->setAction(['uses' => fn () => response()->noContent(), 'as' => $route->getName()]);
        $this->assertNull(QuotationAvailability::disabledReason($route));
        $this->artisan('approval:coverage', ['--strict' => true])
            ->expectsOutput('UNMAPPED write routes: 2')
            ->expectsOutput('UNMAPPED: POST business.admin.sales.quotations.store')->assertExitCode(1);
    }
}

<?php

namespace Tests\Feature;

use App\Models\{Business, BusinessCategory, BusinessCategoryMenu, BusinessMenu, BusinessModule, BusinessRole, BusinessSubscription, BusinessUser, BusinessUserAccess, Menu, Module, SubscriptionPlanMenu, User};
use App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule;
use App\Models\Authority\Admin\NavigationManagement\Menus\AuthorityMenu;
use App\Models\Authority\Admin\NavigationManagement\ChildMenus\AuthorityChildMenu;
use App\Models\Authority\Admin\Authorization\Roles\AuthorityRole;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\{AuthorityPermission, AuthorityRolePermission};
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalScopeResolver;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchRoutePolicy;
use App\Services\Public\Business\Admin\Settings\Audit\ActivityLogs\AuditTableResolver;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use App\Services\Public\Business\Admin\Settings\Subscription\SubscriptionRoutes;
use Database\Seeders\{InventorySubscriptionNavigationSeeder, ModuleMenuSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventorySubscriptionIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $identity = User::create(['name' => 'Owner', 'email' => 'integration@example.test', 'approval_status' => 'Approved']);
        $business = Business::create(['name' => 'Integration Store', 'domain' => 'inventory-billing', 'owner_id' => $identity->id,
            'category_id' => BusinessCategory::where('slug', 'retail')->value('id'), 'approval_status' => 'Approved']);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Owner', 'is_owner' => true, 'approval_status' => 'Approved']);
        $actor = BusinessUser::create(['business_id' => $business->id, 'user_id' => $identity->id, 'role_id' => $role->id,
            'name' => 'Owner', 'email' => $identity->email, 'password' => 'test-only-password', 'approval_status' => 'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        return [$business, $actor];
    }

    public function test_receive_upgrade_copies_the_existing_scope_once_and_keeps_explicit_denials(): void
    {
        [$business, $owner] = $this->tenant();
        $purchase = Module::where('slug', 'purchase')->sole();
        $inventory = Module::where('slug', 'inventory')->sole();
        $source = Menu::where('module_id', $purchase->id)->where('slug', 'receiving')->sole();
        $target = Menu::where('module_id', $inventory->id)->where('slug', 'po-receive')->sole();
        BusinessUserAccess::create(['business_user_id' => $owner->id, 'module_id' => $purchase->id, 'menu_id' => $source->id,
            'can_view' => true, 'can_create' => true, 'can_update' => true, 'can_delete' => true, 'approval_status' => 'Approved']);
        $denial = BusinessMenu::where('business_id', $business->id)->where('menu_id', $target->id)->sole();
        $denial->update(['source' => 'Override', 'is_enabled' => false]);
        $planId = BusinessSubscription::where('business_id', $business->id)->value('plan_id');
        SubscriptionPlanMenu::where('subscription_plan_id', $planId)->where('menu_id', $target->id)->forceDelete();
        $sourcePlan = SubscriptionPlanMenu::where('subscription_plan_id', $planId)->where('menu_id', $source->id)->sole();
        $sourcePlan->update(['is_enabled' => false]);

        $this->seed(InventorySubscriptionNavigationSeeder::class);
        $this->assertDatabaseHas('business_user_accesses', ['business_user_id' => $owner->id, 'module_id' => $inventory->id,
            'menu_id' => $target->id, 'can_view' => true, 'can_create' => true, 'can_update' => false, 'can_delete' => false]);
        $this->assertFalse((bool) $denial->fresh()->is_enabled);
        $this->assertFalse((bool) SubscriptionPlanMenu::where('subscription_plan_id', $planId)->where('menu_id', $target->id)->sole()->is_enabled);
        $copied = BusinessUserAccess::where('business_user_id', $owner->id)->where('menu_id', $target->id)->sole();
        $copied->update(['can_view' => false, 'can_create' => false]);
        $this->seed(InventorySubscriptionNavigationSeeder::class);
        $this->assertFalse((bool) $copied->fresh()->can_view);
        $this->assertSame(1, BusinessUserAccess::where('business_user_id', $owner->id)->where('menu_id', $target->id)->count());
        $this->assertSame(['stock-in', 'po-receive', 'stock', 'movements'], $inventory->menus()->orderBy('sort_order')->pluck('slug')->all());
    }

    public function test_expired_plan_exposes_only_billing_and_effective_parent_denials_still_apply(): void
    {
        [$business, $owner] = $this->tenant();
        $subscription = BusinessSubscription::where('business_id', $business->id)->sole();
        $subscription->update(['ends_at' => now()->subDay()]);
        $navigation = app(BusinessNavigation::class);
        $tree = $navigation->forBusiness($business, $owner);
        $this->assertSame(['settings'], $tree->pluck('slug')->all());
        $this->assertSame(['subscription'], $tree->sole()->menus->pluck('slug')->all());
        $settings = Module::where('slug', 'settings')->sole();
        BusinessModule::where('business_id', $business->id)->where('module_id', $settings->id)
            ->update(['source' => 'Override', 'is_enabled' => false, 'business_subscription_id' => $subscription->id]);
        $this->assertTrue($navigation->forBusiness($business, $owner)->isEmpty());
        BusinessModule::where('business_id', $business->id)->where('module_id', $settings->id)
            ->update(['is_enabled' => true]);
        $menu = Menu::where('module_id', $settings->id)->where('slug', 'subscription')->sole();
        BusinessCategoryMenu::where('business_category_id', $business->category_id)->where('menu_id', $menu->id)->delete();
        $this->assertTrue($navigation->forBusiness($business, $owner)->isEmpty());
        $this->seed(InventorySubscriptionNavigationSeeder::class);
        $this->assertTrue($navigation->forBusiness($business, $owner)->isEmpty(), 'Upgrade must not restore a deleted billing grant.');
    }

    public function test_an_active_plan_does_not_give_ordinary_staff_implicit_billing_access(): void
    {
        [$business, $owner] = $this->tenant();
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Manager', 'approval_status' => 'Approved']);
        $identity = User::create(['name' => 'Manager', 'email' => 'manager@example.test', 'approval_status' => 'Approved']);
        $staff = BusinessUser::create(['business_id' => $business->id, 'user_id' => $identity->id, 'role_id' => $role->id, 'name' => 'Manager',
            'email' => 'manager@example.test', 'password' => 'test-only-password', 'all_branches' => true, 'approval_status' => 'Approved']);
        $settings = Module::where('slug', 'settings')->sole();
        $menu = Menu::where('module_id', $settings->id)->where('slug', 'subscription')->sole();
        $navigation = app(BusinessNavigation::class);
        $this->assertFalse($navigation->canViewMenu($business, $staff, $menu->id));
        $this->seed(InventorySubscriptionNavigationSeeder::class);
        $this->assertFalse($navigation->canViewMenu($business, $staff, $menu->id));
        BusinessUserAccess::create(['business_user_id' => $staff->id, 'module_id' => $settings->id, 'menu_id' => $menu->id,
            'can_view' => true, 'can_create' => false, 'approval_status' => 'Approved']);
        $this->assertTrue($navigation->canViewMenu($business, $staff, $menu->id));
        $staff->update(['all_branches' => false]);
        $this->assertFalse($navigation->canViewMenu($business, $staff, $menu->id));
    }

    public function test_authority_upgrade_keeps_denials_and_does_not_promote_users_or_reset_roles(): void
    {
        $this->seed(ModuleMenuSeeder::class);
        $module = AuthorityModule::create(['slug' => 'businesses', 'name' => 'Businesses', 'approval_status' => 'Approved']);
        $menu = AuthorityMenu::create(['module_id' => $module->id, 'slug' => 'subscriptions', 'name' => 'Subscriptions', 'approval_status' => 'Approved']);
        $child = AuthorityChildMenu::create(['menu_id' => $menu->id, 'slug' => 'payments', 'name' => 'Payments', 'approval_status' => 'Approved']);
        $role = AuthorityRole::create(['name' => 'Admin', 'is_system' => true, 'approval_status' => 'Approved']);
        $denial = AuthorityRoleAccess::create(['role_id' => $role->id, 'scope_type' => 'child', 'scope_id' => $child->id,
            'can_view' => false, 'can_create' => false, 'can_update' => false, 'approval_status' => 'Approved']);
        $permission = AuthorityPermission::create(['key' => 'subscription.payment.manage', 'name' => 'Review', 'approval_status' => 'Approved']);
        $disabled = AuthorityRolePermission::create(['role_id' => $role->id, 'permission_id' => $permission->id, 'is_active' => false, 'approval_status' => 'Approved']);
        $this->seed(InventorySubscriptionNavigationSeeder::class);
        $this->seed(InventorySubscriptionNavigationSeeder::class);
        $this->assertFalse((bool) $denial->fresh()->can_view);
        $this->assertFalse((bool) $disabled->fresh()->is_active);
        $this->assertDatabaseCount('authority_users', 0);
        $this->assertSame(1, AuthorityChildMenu::where('menu_id', $menu->id)->where('slug', 'payment-methods')->count());
        $this->assertSame(1, AuthorityPermission::where('key', 'subscription.payment-method.manage')->count());
    }

    public function test_route_classification_and_non_replayable_billing_writes_are_explicit(): void
    {
        foreach (['index', 'show', 'store'] as $suffix) {
            $this->assertSame('scoped', BranchRoutePolicy::classify('business.admin.inventory.po-receive.'.$suffix));
        }
        foreach (SubscriptionRoutes::all() as $route) $this->assertSame('management', BranchRoutePolicy::classify($route));
        foreach (SubscriptionRoutes::writes() as $route) $this->assertNull(app(ApprovalScopeResolver::class)->action($route, 'POST'));
        $this->assertSame('purchases', AuditTableResolver::fromPath('/inventory/po-receive/42'));
        $this->assertSame('subscription_payments', AuditTableResolver::fromPath('/settings/subscription/payments/42'));
    }
}

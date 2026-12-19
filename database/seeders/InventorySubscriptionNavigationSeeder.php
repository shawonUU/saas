<?php

namespace Database\Seeders;

use App\Models\{BusinessCategoryMenu, BusinessCategoryModule, BusinessMenu, BusinessModule, BusinessUserAccess, Menu, Module, SubscriptionPlanMenu, SubscriptionPlanModule};
use App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule;
use App\Models\Authority\Admin\NavigationManagement\Menus\AuthorityMenu;
use App\Models\Authority\Admin\NavigationManagement\ChildMenus\AuthorityChildMenu;
use App\Models\Authority\Admin\Authorization\Roles\AuthorityRole;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\{AuthorityPermission, AuthorityRolePermission};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Add the requested screens without resetting plans, permissions, users or retired menus. */
class InventorySubscriptionNavigationSeeder extends Seeder
{
    private const FRESH_METADATA = ['code', 'created_by', 'updated_by', 'created_ip', 'updated_ip', 'created_user_agent', 'updated_user_agent'];

    public function run(): void
    {
        DB::transaction(function (): void {
            $inventory = Module::where('slug', 'inventory')->firstOrFail();
            $receive = $this->menu($inventory, 'po-receive', 'PO Receive', 'পিও গ্রহণ', 'package-check', 1);
            if (!$receive->trashed()) {
                foreach (['stock-in' => 0, 'stock' => 2, 'movements' => 3] as $slug => $sort) {
                    Menu::where('module_id', $inventory->id)->where('slug', $slug)->update(['sort_order' => $sort]);
                }
                $purchase = Module::where('slug', 'purchase')->first();
                $source = $purchase ? Menu::where('module_id', $purchase->id)->where('slug', 'receiving')->first() : null;
                if ($source) $this->copyReceiving($source, $receive);
            }

            $settings = Module::where('slug', 'settings')->firstOrFail();
            $billing = $this->menu($settings, 'subscription', 'Subscription', 'সাবস্ক্রিপশন', 'credit-card', 0);
            if (!$billing->trashed()) $this->billingEntitlements($settings, $billing);
            $this->authorityBilling();
        });
    }

    private function menu(Module $module, string $slug, string $name, string $bn, string $icon, int $sort): Menu
    {
        $menu = Menu::withTrashed()->firstOrCreate(['module_id' => $module->id, 'slug' => $slug], [
            'name' => $name, 'name_bn' => $bn, 'icon' => $icon, 'sort_order' => $sort,
            'is_active' => true, 'approval_status' => 'Approved',
        ]);
        if (!$menu->trashed()) $menu->update(['name' => $name, 'name_bn' => $bn, 'icon' => $icon, 'sort_order' => $sort]);
        return $menu;
    }

    private function copyReceiving(Menu $source, Menu $target): void
    {
        foreach ([
            BusinessCategoryMenu::class => ['business_category_id'],
            SubscriptionPlanMenu::class => ['subscription_plan_id', 'business_category_id'],
            BusinessMenu::class => ['business_id'],
        ] as $model => $keys) {
            $model::withTrashed()->where('menu_id', $source->id)->orderBy('id')->chunkById(200, function ($rows) use ($model, $keys, $source, $target): void {
                foreach ($rows as $row) {
                    $existing = $model::withTrashed()->where('menu_id', $target->id);
                    foreach ($keys as $key) $existing->where($key, $row->{$key});
                    if ($existing->exists()) continue;
                    $copy = $row->replicate(self::FRESH_METADATA);
                    $copy->menu_id = $target->id;
                    if ($model === BusinessCategoryMenu::class) {
                        $parent = BusinessCategoryModule::where('business_category_id', $row->business_category_id)->where('module_id', $source->module_id)
                            ->where('is_active', true)->where('approval_status', 'Approved')->exists();
                        if (!$parent) continue;
                        $copy->is_active = (bool) $row->is_active && $parent;
                    } elseif ($model === SubscriptionPlanMenu::class) {
                        $parent = SubscriptionPlanModule::where('subscription_plan_id', $row->subscription_plan_id)->where('business_category_id', $row->business_category_id)
                            ->where('module_id', $source->module_id)->where('is_enabled', true)->where('is_active', true)->where('approval_status', 'Approved')->exists();
                        $copy->is_enabled = (bool) $row->is_enabled && $parent;
                    } else {
                        $parent = BusinessModule::where('business_id', $row->business_id)->where('module_id', $source->module_id)->first();
                        if ($parent && !$parent->is_enabled) $copy->is_enabled = false;
                    }
                    $copy->save();
                }
            });
        }
        BusinessUserAccess::withTrashed()->where('module_id', $source->module_id)->where('menu_id', $source->id)->whereNull('child_menu_id')
            ->orderBy('id')->chunkById(200, function ($rows) use ($target): void {
                foreach ($rows as $row) {
                    if (BusinessUserAccess::withTrashed()->where('business_user_id', $row->business_user_id)->where('module_id', $target->module_id)
                        ->where('menu_id', $target->id)->whereNull('child_menu_id')->exists()) continue;
                    $copy = $row->replicate(self::FRESH_METADATA);
                    $copy->module_id = $target->module_id;
                    $copy->menu_id = $target->id;
                    $copy->can_update = false;
                    $copy->can_delete = false;
                    $copy->save();
                }
            });
    }

    private function billingEntitlements(Module $settings, Menu $billing): void
    {
        // Billing is category-authorized. It remains reachable for renewal when the plan expires.
        // Existing target denials (including soft deletion) always survive re-running this seeder.
        BusinessCategoryModule::withTrashed()->where('module_id', $settings->id)->orderBy('id')->chunkById(200, function ($rows) use ($billing): void {
            foreach ($rows as $row) {
                BusinessCategoryMenu::withTrashed()->firstOrCreate(['business_category_id' => $row->business_category_id, 'menu_id' => $billing->id], [
                    'is_active' => $row->is_active, 'approval_status' => $row->approval_status, 'deleted_at' => $row->deleted_at,
                ]);
            }
        });
        SubscriptionPlanModule::withTrashed()->where('module_id', $settings->id)->orderBy('id')->chunkById(200, function ($rows) use ($billing): void {
            foreach ($rows as $row) {
                SubscriptionPlanMenu::withTrashed()->firstOrCreate([
                    'subscription_plan_id' => $row->subscription_plan_id, 'business_category_id' => $row->business_category_id, 'menu_id' => $billing->id,
                ], ['is_enabled' => $row->is_enabled, 'is_active' => $row->is_active, 'approval_status' => $row->approval_status, 'deleted_at' => $row->deleted_at]);
            }
        });
        // Owners have their normal explicit owner access. Staff must be delegated billing access.
    }

    private function authorityBilling(): void
    {
        $module = AuthorityModule::where('slug', 'businesses')->first();
        $menu = $module ? AuthorityMenu::where('module_id', $module->id)->where('slug', 'subscriptions')->first() : null;
        if (!$menu) return; // Fresh installations use AuthorityAdminSeeder; never recreate removed parents.
        $admin = AuthorityRole::where('name', 'Admin')->where('is_system', true)->where('is_active', true)->where('approval_status', 'Approved')->first();
        foreach ([
            'payment-methods' => ['Payment Methods', 'পেমেন্ট পদ্ধতি', 20],
            'payments' => ['Subscription Payments', 'সাবস্ক্রিপশন পেমেন্ট', 30],
        ] as $slug => [$name, $bn, $sort]) {
            $child = AuthorityChildMenu::withTrashed()->firstOrCreate(['menu_id' => $menu->id, 'slug' => $slug], [
                'name' => $name, 'name_bn' => $bn, 'route_name' => 'authority.admin.businesses.subscriptions.'.$slug.'.index',
                'sort_order' => $sort, 'is_active' => true, 'approval_status' => 'Approved',
            ]);
            if ($admin && !$child->trashed()) AuthorityRoleAccess::withTrashed()->firstOrCreate(['role_id' => $admin->id, 'scope_type' => 'child', 'scope_id' => $child->id], [
                'can_view' => true, 'can_create' => true, 'can_update' => true, 'can_delete' => false, 'is_active' => true, 'approval_status' => 'Approved',
            ]);
        }
        foreach ([
            'subscription.payment.manage' => ['Review subscription payments', 'সাবস্ক্রিপশন পেমেন্ট যাচাই'],
            'subscription.payment-method.manage' => ['Manage subscription payment methods', 'সাবস্ক্রিপশন পেমেন্ট পদ্ধতি পরিচালনা'],
        ] as $key => [$name, $bn]) {
            $permission = AuthorityPermission::withTrashed()->firstOrCreate(['key' => $key], [
                'name' => $name, 'name_bn' => $bn, 'is_active' => true, 'approval_status' => 'Approved',
            ]);
            if ($admin && !$permission->trashed()) AuthorityRolePermission::withTrashed()->firstOrCreate(['role_id' => $admin->id, 'permission_id' => $permission->id], [
                'is_active' => true, 'approval_status' => 'Approved',
            ]);
        }
    }
}

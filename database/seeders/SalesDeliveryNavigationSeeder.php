<?php

namespace Database\Seeders;

use App\Models\{BusinessCategoryMenu, BusinessMenu, BusinessUserAccess, ChildMenu, Menu, Module, SubscriptionPlanMenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Upgrade only these menus. Keep existing IDs, plans, denials and approval scopes. */
class SalesDeliveryNavigationSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $sales = Module::where('slug', 'sales')->firstOrFail();
            $orders = Menu::where('module_id', $sales->id)->where('slug', 'orders')->firstOrFail();
            $orders->update(['name' => 'All Orders', 'name_bn' => 'সকল অর্ডার', 'sort_order' => 1]);
            foreach ([
                'create-order' => ['Create Order', 'অর্ডার তৈরি', 'file-plus', 0],
                'online-orders' => ['Online Orders', 'অনলাইন অর্ডার', 'shopping-basket', 2],
            ] as $slug => [$name, $nameBn, $icon, $sort]) {
                $menu = Menu::withTrashed()->firstOrCreate(['module_id' => $sales->id, 'slug' => $slug], [
                    'name' => $name, 'name_bn' => $nameBn, 'icon' => $icon, 'sort_order' => $sort,
                    'approval_status' => 'Approved', 'is_active' => true,
                ]);
                if ($menu->trashed()) continue; // An explicit retirement is not an upgrade grant.
                $menu->update(['name' => $name, 'name_bn' => $nameBn, 'icon' => $icon, 'sort_order' => $sort]);
                $this->copyEntitlements($orders, $menu, $slug === 'create-order');
            }
            foreach (['retail-pos' => 3, 'restaurant-pos' => 4, 'returns' => 5, 'discounts' => 6, 'reports' => 7, 'settings' => 8] as $slug => $sort) {
                Menu::where('module_id', $sales->id)->where('slug', $slug)->update(['sort_order' => $sort]);
            }
            $logistics = Module::where('slug', 'logistics')->firstOrFail();
            $keep = [
                'delivery' => ['Deliveries', 'ডেলিভারি', 'package', 'delivery-list', 'Delivery Workspace', 'ডেলিভারি ওয়ার্কস্পেস'],
                'courier' => ['Courier', 'কুরিয়ার', 'truck', 'courier-booking', 'Courier Bookings', 'কুরিয়ার বুকিং'],
                'cod' => ['Cash on Delivery', 'ক্যাশ অন ডেলিভারি', 'banknote', 'cod-collection', 'COD Collections', 'COD আদায়'],
                'reports' => ['Reports', 'রিপোর্ট', 'chart-no-axes-combined', 'delivery-report', 'Delivery Report', 'ডেলিভারি রিপোর্ট'],
            ];
            foreach ($keep as $slug => [$name, $bn, $icon, $childSlug, $childName, $childBn]) {
                $menu = Menu::where('module_id', $logistics->id)->where('slug', $slug)->first();
                if (!$menu) continue; // Never invent a plan entitlement when a module was removed.
                $menu->update(['name' => $name, 'name_bn' => $bn, 'icon' => $icon]);
                $child = ChildMenu::where('menu_id', $menu->id)->where('slug', $childSlug)->first();
                $child?->update(['name' => $childName, 'name_bn' => $childBn, 'sort_order' => 0]);
            }
            // These old seeded entries had no implementation. Retain historical IDs
            // while removing dead screens; custom entries and granted real screens survive.
            $retire = [
                'delivery' => ['ready-to-ship', 'delivery-tracking', 'returned-delivery'],
                'courier' => ['courier-partners'],
                'cod' => ['cod-settlement'],
                'settings' => ['delivery-methods', 'delivery-zones', 'delivery-charges', 'courier-integration'],
                'reports' => ['courier-report', 'cod-report', 'return-report'],
            ];
            foreach ($retire as $slug => $children) {
                $menu = Menu::where('module_id', $logistics->id)->where('slug', $slug)->first();
                if (!$menu) continue;
                ChildMenu::where('menu_id', $menu->id)->whereIn('slug', $children)->update(['is_active' => false]);
                if ($slug === 'settings' && !ChildMenu::where('menu_id', $menu->id)->where('is_active', true)->exists()) {
                    $menu->update(['is_active' => false]);
                }
            }
        });
    }

    private function copyEntitlements(Menu $source, Menu $target, bool $createOnly): void
    {
        // Inherit exactly the existing Orders category/plan/override, including explicit
        // denials. Never overwrite a target access record on repeated deployments.
        foreach ([
            BusinessCategoryMenu::class => ['business_category_id'],
            SubscriptionPlanMenu::class => ['subscription_plan_id', 'business_category_id'],
            BusinessMenu::class => ['business_id'],
        ] as $model => $keys) {
            $model::withTrashed()->where('menu_id', $source->id)->orderBy('id')->chunkById(200, function ($rows) use ($model, $keys, $target): void {
                foreach ($rows as $row) {
                    $query = $model::withTrashed()->where('menu_id', $target->id);
                    foreach ($keys as $key) $query->where($key, $row->{$key});
                    if ($query->exists()) continue;
                    $copy = $row->replicate(['code', 'created_by', 'updated_by', 'created_ip', 'updated_ip', 'created_user_agent', 'updated_user_agent']);
                    $copy->menu_id = $target->id;
                    $copy->save();
                }
            });
        }
        BusinessUserAccess::withTrashed()->where('module_id', $source->module_id)->where('menu_id', $source->id)->whereNull('child_menu_id')->orderBy('id')
            ->chunkById(200, function ($rows) use ($target, $createOnly): void {
                foreach ($rows as $row) {
                    if (BusinessUserAccess::withTrashed()->where('business_user_id', $row->business_user_id)->where('module_id', $target->module_id)->where('menu_id', $target->id)->whereNull('child_menu_id')->exists()) continue;
                    $copy = $row->replicate(['code', 'created_by', 'updated_by', 'created_ip', 'updated_ip', 'created_user_agent', 'updated_user_agent']);
                    $copy->menu_id = $target->id;
                    $copy->can_view = (bool)$row->can_view && (!$createOnly || (bool)$row->can_create);
                    $copy->can_create = $createOnly && (bool)$row->can_create;
                    $copy->can_update = !$createOnly && (bool)$row->can_update;
                    $copy->can_delete = false;
                    $copy->save();
                }
            });
    }
}

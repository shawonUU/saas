<?php

use App\Models\BusinessCategory;
use App\Models\BusinessCategoryMenu;
use App\Models\BusinessCategoryModule;
use App\Models\Menu;
use App\Models\Module;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanMenu;
use App\Models\SubscriptionPlanModule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $active = ['is_active' => true, 'approval_status' => 'Approved'];
            $inventory = Module::where('slug', 'inventory')->where($active)->lockForUpdate()->first();
            if (!$inventory) {
                return; // ModuleMenuSeeder supplies the definition after a fresh migration.
            }

            $menu = Menu::withTrashed()->firstOrCreate(
                ['module_id' => $inventory->id, 'slug' => 'stock-in'],
                ['name' => 'Stock In', 'name_bn' => 'স্টক ইন', 'icon' => 'warehouse', 'sort_order' => 0] + $active
            );
            if ($menu->trashed() || !$menu->is_active || $menu->approval_status !== 'Approved') {
                return;
            }

            $categories = BusinessCategory::whereIn('slug', ['retail', 'restaurant'])->where($active)
                ->whereIn('id', BusinessCategoryModule::where('module_id', $inventory->id)
                    ->where($active)->select('business_category_id'))->get();

            foreach ($categories as $category) {
                $mapping = BusinessCategoryMenu::withTrashed()->firstOrCreate(
                    ['business_category_id' => $category->id, 'menu_id' => $menu->id], $active
                );
                if ($mapping->trashed() || !$mapping->is_active || $mapping->approval_status !== 'Approved') {
                    continue;
                }

                $plan = SubscriptionPlan::where('business_category_id', $category->id)
                    ->where('slug', $category->slug.'-basic')->where($active)
                    ->whereIn('id', SubscriptionPlanModule::where('module_id', $inventory->id)
                        ->where('business_category_id', $category->id)->where('is_enabled', true)
                        ->where($active)->select('subscription_plan_id'))->first();
                if ($plan) {
                    SubscriptionPlanMenu::withTrashed()->firstOrCreate([
                        'business_category_id' => $category->id, 'subscription_plan_id' => $plan->id,
                        'menu_id' => $menu->id,
                    ], ['is_enabled' => true] + $active);
                }
            }
        });
    }

    public function down(): void
    {
        // This menu and its permissions may have existed before installation.
    }
};

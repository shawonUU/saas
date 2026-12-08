<?php

use App\Models\BusinessCategoryChildMenu;
use App\Models\BusinessCategoryMenu;
use App\Models\BusinessCategoryModule;
use App\Models\ChildMenu;
use App\Models\Menu;
use App\Models\Module;
use App\Models\SubscriptionPlanChildMenu;
use App\Models\SubscriptionPlanMenu;
use App\Models\SubscriptionPlanModule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->registerEcommerceSettings();
        $this->registerBusinessDate();
        $this->registerApprovalNavigation();
        $this->registerAuthorityNotifications();
    }

    private function registerEcommerceSettings(): void
    {
        DB::transaction(function (): void {
            $settings = Module::where('slug', 'settings')->first();
            $ecommerce = Module::where('slug', 'ecommerce')->first();
            if (! $settings || ! $ecommerce) {
                return; // A fresh install's ModuleMenuSeeder registers everything.
            }
            $businessMenu = Menu::where('module_id', $settings->id)->where('slug', 'business')->first();
            $businessGeneral = $businessMenu ? ChildMenu::where('menu_id', $businessMenu->id)
                ->where('slug', 'general-settings')->first() : null;
            if (! $businessGeneral) {
                return;
            }

            $menu = Menu::withTrashed()->firstOrCreate(
                ['module_id' => $settings->id, 'slug' => 'ecommerce'],
                ['name' => 'E-commerce', 'name_bn' => 'ই-কমার্স', 'icon' => 'shopping-bag',
                    'sort_order' => 2, 'is_active' => true, 'approval_status' => 'Approved']
            );
            $child = ChildMenu::withTrashed()->firstOrCreate(
                ['menu_id' => $menu->id, 'slug' => 'general-settings'],
                ['name' => 'General Settings', 'name_bn' => 'সাধারণ সেটিংস',
                    'sort_order' => 0, 'is_active' => true, 'approval_status' => 'Approved']
            );

            // Do not grant a storefront setting to a category that lacks E-commerce.
            $settingsCategoryIds = BusinessCategoryModule::where('module_id', $settings->id)
                ->where('is_active', true)->where('approval_status', 'Approved')->pluck('business_category_id');
            $ecommerceCategoryIds = BusinessCategoryModule::where('module_id', $ecommerce->id)
                ->where('is_active', true)->where('approval_status', 'Approved')->pluck('business_category_id')->all();
            $businessCategoryIds = BusinessCategoryMenu::where('menu_id', $businessMenu->id)
                ->where('is_active', true)->where('approval_status', 'Approved')
                ->pluck('business_category_id')->all();
            $generalCategoryIds = BusinessCategoryChildMenu::where('child_menu_id', $businessGeneral->id)
                ->where('is_active', true)->where('approval_status', 'Approved')
                ->pluck('business_category_id')->all();

            foreach ($settingsCategoryIds->intersect($ecommerceCategoryIds)
                ->intersect($businessCategoryIds)->intersect($generalCategoryIds) as $categoryId) {
                $categoryId = (int) $categoryId;
                BusinessCategoryMenu::firstOrCreate(
                    ['business_category_id' => $categoryId, 'menu_id' => $menu->id],
                    ['is_active' => true, 'approval_status' => 'Approved']
                );
                BusinessCategoryChildMenu::firstOrCreate(
                    ['business_category_id' => $categoryId, 'child_menu_id' => $child->id],
                    ['is_active' => true, 'approval_status' => 'Approved']
                );

                // Honor existing plan restrictions: grant only plans that already
                // include Business Settings and E-commerce, never override disabled plans.
                $settingsPlans = SubscriptionPlanMenu::where('business_category_id', $categoryId)
                    ->where('menu_id', $businessMenu->id)->where('is_enabled', true)
                    ->where('is_active', true)->where('approval_status', 'Approved')
                    ->pluck('subscription_plan_id');
                $generalPlans = SubscriptionPlanChildMenu::where('business_category_id', $categoryId)
                    ->where('child_menu_id', $businessGeneral->id)->where('is_enabled', true)
                    ->where('is_active', true)->where('approval_status', 'Approved')
                    ->pluck('subscription_plan_id')->all();
                $ecommercePlans = SubscriptionPlanModule::where('business_category_id', $categoryId)
                    ->where('module_id', $ecommerce->id)->where('is_enabled', true)
                    ->where('is_active', true)->where('approval_status', 'Approved')
                    ->pluck('subscription_plan_id')->all();

                foreach ($settingsPlans->intersect($generalPlans)->intersect($ecommercePlans) as $planId) {
                    SubscriptionPlanMenu::withTrashed()->firstOrCreate(
                        ['subscription_plan_id' => (int) $planId, 'business_category_id' => $categoryId, 'menu_id' => $menu->id],
                        ['is_enabled' => true, 'is_active' => true, 'approval_status' => 'Approved']
                    );
                    SubscriptionPlanChildMenu::withTrashed()->firstOrCreate(
                        ['subscription_plan_id' => (int) $planId, 'business_category_id' => $categoryId, 'child_menu_id' => $child->id],
                        ['is_enabled' => true, 'is_active' => true, 'approval_status' => 'Approved']
                    );
                }
            }
        });
    }

    private function registerBusinessDate(): void
    {
        $module = DB::table('modules')->where('slug', 'settings')->first();
        if (! $module) return;
        $menu = DB::table('menus')->where('module_id', $module->id)->where('slug', 'business')->first();
        if (! $menu) return;
        $child = DB::table('child_menus')->where('menu_id', $menu->id)->where('slug', 'business-date')->first();
        if (! $child) {
            $id = DB::table('child_menus')->insertGetId([
                'menu_id' => $menu->id, 'slug' => 'business-date', 'name' => 'Business Date',
                'name_bn' => 'বিজনেস তারিখ', 'sort_order' => 2,
                'code' => 'SET-BUS-DATE', 'is_active' => true, 'approval_status' => 'Approved',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } else $id = $child->id;
        // Existing business/category/subscription gates stay authoritative.
        $categories = DB::table('business_category_menus')->where('menu_id', $menu->id)->pluck('business_category_id');
        foreach ($categories as $categoryId) {
            DB::table('business_category_child_menus')->updateOrInsert(
                ['business_category_id' => $categoryId, 'child_menu_id' => $id],
                ['code' => 'BD-CAT-'.$categoryId, 'is_active' => true, 'approval_status' => 'Approved', 'updated_at' => now()]
            );
        }
        $plans = DB::table('subscription_plan_menus')->where('menu_id', $menu->id)
            ->where('is_enabled', true)->where('is_active', true)->where('approval_status', 'Approved')
            ->select('subscription_plan_id', 'business_category_id')->get();
        foreach ($plans as $plan) {
            if (! $categories->contains($plan->business_category_id)) continue;
            DB::table('subscription_plan_child_menus')->updateOrInsert([
                'subscription_plan_id' => $plan->subscription_plan_id,
                'business_category_id' => $plan->business_category_id, 'child_menu_id' => $id,
            ], [
                'code' => 'BD-PLAN-'.$plan->subscription_plan_id.'-'.$plan->business_category_id,
                'is_active' => true, 'is_enabled' => true,
                'approval_status' => 'Approved', 'updated_at' => now(),
            ]);
        }
    }

    private function registerApprovalNavigation(): void
    {
        if (!Schema::hasTable('modules')) return;
        $module=DB::table('modules')->where('slug','approval')->first();
        $moduleId=$module?->id ?? DB::table('modules')->insertGetId([
            'slug'=>'approval','name'=>'Approval','name_bn'=>'অনুমতি', 'icon'=>'shield',
            'code'=>'APPR-MOD-GLOBAL','is_active'=>true,'approval_status'=>'Approved',
            'sort_order'=>95,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $menuIds=[];
        foreach ([['approval-workflows','Approval Workflows','অনুমতি ওয়ার্কফ্লো'],
                  ['pending-approvals','Pending Approvals','অপেক্ষারত অনুমতি']] as [$slug,$name,$bn]) {
            $existing=DB::table('menus')->where('module_id',$moduleId)->where('slug',$slug)->first();
            $menuIds[]=$existing?->id ?? DB::table('menus')->insertGetId([
                'module_id'=>$moduleId,'slug'=>$slug,'name'=>$name,'name_bn'=>$bn,
                'icon'=>'ticket','code'=>'APPR-MENU-'.strtoupper(str_replace('-','',$slug)),
                'is_active'=>true,'approval_status'=>'Approved','sort_order'=>0,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        // Create ONLY missing entitlements. Never flip an existing disabled mapping:
        // Authority, category and subscription can deliberately deny an Approval feature.
        foreach (DB::table('business_categories')->where('is_active',true)->where('approval_status','Approved')->pluck('id') as $categoryId) {
            $this->addMissing('business_category_modules',
                ['business_category_id'=>$categoryId,'module_id'=>$moduleId],
                ['code'=>'APPR-CAT-'.$categoryId,'is_active'=>true,'approval_status'=>'Approved']);
            foreach ($menuIds as $menuId) $this->addMissing('business_category_menus',
                ['business_category_id'=>$categoryId,'menu_id'=>$menuId],
                ['code'=>'APPR-CATM-'.$categoryId.'-'.$menuId,'is_active'=>true,'approval_status'=>'Approved']);
            foreach (DB::table('subscription_plans')->where('business_category_id',$categoryId)
                        ->where('is_active',true)->where('approval_status','Approved')->pluck('id') as $planId) {
                $this->addMissing('subscription_plan_modules',
                    ['subscription_plan_id'=>$planId,'business_category_id'=>$categoryId,'module_id'=>$moduleId],
                    ['code'=>'APPR-PLAN-'.$planId.'-'.$categoryId,'is_active'=>true,'is_enabled'=>true,'approval_status'=>'Approved']);
                foreach ($menuIds as $menuId) $this->addMissing('subscription_plan_menus',
                    ['subscription_plan_id'=>$planId,'business_category_id'=>$categoryId,'menu_id'=>$menuId],
                    ['code'=>'APPR-PLANM-'.$planId.'-'.$menuId,'is_active'=>true,'is_enabled'=>true,'approval_status'=>'Approved']);
            }
        }
    }

    private function addMissing(string $table, array $where, array $defaults): void
    {
        if (DB::table($table)->where($where)->exists()) return;
        DB::table($table)->insert($where+$defaults+['created_at'=>now(),'updated_at'=>now()]);
    }

    private function registerAuthorityNotifications(): void
    {
        $module=DB::table('authority_modules')->where('slug','platform-settings')->first();
        if(!$module){$id=DB::table('authority_modules')->insertGetId(['slug'=>'platform-settings','name'=>'Authority Settings','name_bn'=>'অথরিটি সেটিংস','icon'=>'settings','sort_order'=>30,'code'=>'AUTH-PLAT-SET','is_active'=>true,'approval_status'=>'Approved','created_at'=>now(),'updated_at'=>now()]);}else $id=$module->id;
        $menu=DB::table('authority_menus')->where('module_id',$id)->where('slug','notifications')->first();
        if(!$menu){$mid=DB::table('authority_menus')->insertGetId(['module_id'=>$id,'slug'=>'notifications','name'=>'Notifications','name_bn'=>'নোটিফিকেশন','icon'=>'bell','sort_order'=>40,'code'=>'AUTH-NOTIFY','is_active'=>true,'approval_status'=>'Approved','created_at'=>now(),'updated_at'=>now()]);}else $mid=$menu->id;
        foreach(['dashboard'=>['Dashboard','ড্যাশবোর্ড'],'inbox'=>['Notification Center','নোটিফিকেশন সেন্টার'],'channel-access'=>['Channel Access','চ্যানেল অ্যাক্সেস'],'announcements'=>['Announcements','ঘোষণা'],'templates'=>['Global Templates','গ্লোবাল টেমপ্লেট']] as $slug=>$labels){
            DB::table('authority_child_menus')->insertOrIgnore(['menu_id'=>$mid,'slug'=>$slug,'name'=>$labels[0],'name_bn'=>$labels[1],'route_name'=>'authority.admin.notifications.'.$slug.'.index','sort_order'=>array_search($slug,['dashboard','inbox','channel-access','announcements','templates'],true)*10,'code'=>'AUTH-NOTIFY-'.strtoupper($slug),'is_active'=>true,'approval_status'=>'Approved','created_at'=>now(),'updated_at'=>now()]);
        }
    }

    public function down(): void
    {
        // Shared navigation is removed by the table rollbacks on a fresh database.
        // Do not delete potentially shared entitlements in isolation.
    }
};

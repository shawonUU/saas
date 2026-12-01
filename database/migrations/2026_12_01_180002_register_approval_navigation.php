<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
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

    public function down(): void { /* Preserve subscription and navigation history. */ }
};

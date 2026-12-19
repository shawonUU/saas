<?php

namespace Tests\Feature;

use App\Models\{Business, BusinessCategory, BusinessRole, BusinessUser, BusinessUserAccess, Menu, Module, User};
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchRoutePolicy;
use Database\Seeders\{ModuleMenuSeeder, SalesDeliveryNavigationSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesDeliveryNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_additive_seeder_copies_orders_permissions_without_overwriting_existing_denials(): void
    {
        $this->seed(ModuleMenuSeeder::class);
        $identity = User::create(['name'=>'Owner','email'=>'nav-owner@test.local','approval_status'=>'Approved']);
        $business = Business::create(['owner_id'=>$identity->id,'category_id'=>BusinessCategory::where('slug','retail')->value('id'),'name'=>'Navigation shop','domain'=>'nav-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        $role = BusinessRole::create(['business_id'=>$business->id,'name'=>'Staff','is_owner'=>false,'approval_status'=>'Approved']);
        $actor = BusinessUser::create(['business_id'=>$business->id,'user_id'=>$identity->id,'role_id'=>$role->id,'name'=>'Staff','email'=>'nav-staff@test.local','password'=>'testing-only-password','approval_status'=>'Approved']);
        $module = Module::where('slug','sales')->firstOrFail();
        $orders = Menu::where('module_id',$module->id)->where('slug','orders')->firstOrFail();
        $create = Menu::where('module_id',$module->id)->where('slug','create-order')->firstOrFail();
        $online = Menu::where('module_id',$module->id)->where('slug','online-orders')->firstOrFail();
        BusinessUserAccess::create(['business_user_id'=>$actor->id,'module_id'=>$module->id,'menu_id'=>$orders->id,'can_view'=>true,'can_create'=>true,'can_update'=>true,'approval_status'=>'Approved']);
        $denial = BusinessUserAccess::create(['business_user_id'=>$actor->id,'module_id'=>$module->id,'menu_id'=>$online->id,'can_view'=>false,'can_update'=>false,'approval_status'=>'Approved']);
        $this->seed(SalesDeliveryNavigationSeeder::class);
        $this->assertDatabaseHas('business_user_accesses',['business_user_id'=>$actor->id,'menu_id'=>$create->id,'can_view'=>true,'can_create'=>true,'can_delete'=>false]);
        $this->assertFalse((bool)$denial->fresh()->can_view);
        $this->seed(SalesDeliveryNavigationSeeder::class);
        $this->assertSame(1, BusinessUserAccess::where('business_user_id',$actor->id)->where('menu_id',$create->id)->count());
        $this->assertSame('All Orders',$orders->fresh()->name);
    }

    public function test_new_routes_are_explicitly_classified_for_branch_access(): void
    {
        foreach (['sales.create-order.index','sales.create-order.store','sales.online-orders.index',
            'sales.orders.send-kot','sales.orders.ready-delivery','sales.orders.kot',
            'logistics.delivery.delivery-list.show','logistics.delivery.delivery-list.print',
            'logistics.cod.cod-collection.index','logistics.cod.cod-collection.store','logistics.reports.delivery-report.index'] as $suffix) {
            $this->assertSame('scoped', BranchRoutePolicy::classify('business.admin.'.$suffix), $suffix);
        }
    }
}

<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,ChildMenu,User};
use App\Models\Configurations\{Product,Variant,Warehouse};
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,BranchMembershipService,BranchStockQuery,PrimaryWarehouseAvailability};
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalActionRegistry as Actions,ApprovalPolicyResolver};
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\SidebarNavigation;
use App\Services\Public\Business\Admin\Inventory\Movements\StockTransfer\StockTransferService;
use App\Services\BusinessSubscriptionService;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BranchWarehouseFoundationTest extends TestCase
{
    use RefreshDatabase;
    private function tenant(string $key='location'): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $u=User::create(['name'=>'Owner','email'=>$key.'-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$u->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>$key,'domain'=>$key,'approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $role=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $owner=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$role->id,'name'=>'Owner','email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $staffRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Staff','is_owner'=>false,'approval_status'=>'Approved']);
        $s=User::create(['name'=>'Staff','email'=>$key.'-staff@test.local','approval_status'=>'Approved']);
        $staff=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$s->id,'role_id'=>$staffRole->id,'name'=>'Staff','email'=>$s->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $main=app(Inventory::class)->main($b);return [$b,$owner,$staff,$main];
    }
    private function secondary(Business $b,BusinessUser $owner): array
    {
        $master=app(MasterDataApprovalService::class);
        $request=$master->submit($b,$owner,'branch','create',['code'=>'OUTLET','name'=>'Outlet','name_bn'=>'আউটলেট','is_active'=>true]);
        $this->assertSame('Approved',$request->approval_status);$id=(int)$request->record_id;
        $request=$master->submit($b,$owner,'warehouse','create',['code'=>'OUTLET-WH','name'=>'Outlet Store','branch_id'=>$id,'is_active'=>true]);
        $this->assertSame('Approved',$request->approval_status);return [$id,Warehouse::findOrFail($request->record_id)];
    }
    public function test_notification_navigation_in_a_secondary_branch_respects_the_owner_and_staff_grants(): void
    {
        [$business, $owner, $staff, $main] = $this->tenant();
        [$branchId] = $this->secondary($business, $owner);
        app(BranchMembershipService::class)->submit($business, $owner, $staff->id, [(int) $main->branch_id, $branchId], false);
        $module = Module::where('slug', 'settings')->firstOrFail();
        $menu = $module->menus()->where('slug', 'notifications')->firstOrFail();
        BusinessUserAccess::create([
            'business_user_id' => $staff->id, 'module_id' => $module->id, 'menu_id' => $menu->id,
            'child_menu_id' => null, 'can_view' => true, 'is_active' => true, 'approval_status' => 'Approved',
        ]);

        $request = request();
        $request->attributes->set('current_business', $business);
        $request->attributes->set('current_branch', app(BranchAccess::class)->active($business)->findOrFail($branchId));
        $sidebar = app(SidebarNavigation::class);
        $this->assertTrue($sidebar->hasChild($request, $owner, 'settings', 'notifications', 'notification-management'));
        $this->assertTrue($sidebar->hasChild($request, $staff, 'settings', 'notifications', 'my-notifications'));
        $this->assertFalse($sidebar->hasChild($request, $staff, 'settings', 'notifications', 'notification-management'));
    }

    public function test_single_branch_is_provisioned_and_existing_inventory_stays_unchanged(): void
    {
        [$b,$owner,$staff,$main]=$this->tenant();$access=app(BranchAccess::class);$branch=$access->ensureDefault($b);
        $this->assertSame((int)$branch->id,(int)$main->branch_id);$this->assertFalse($access->multiple($b));$this->assertSame([(int)$branch->id],$access->allowed($b,$staff)->pluck('id')->map(fn($x)=>(int)$x)->all());
        $this->assertDatabaseCount('stock_movements',0);$this->assertDatabaseCount('journals',0);
    }
    public function test_owner_assigns_multiple_branches_and_future_access_is_explicit(): void
    {
        [$b,$owner,$staff,$main]=$this->tenant();[$id,$warehouse]=$this->secondary($b,$owner);$access=app(BranchAccess::class);
        $this->assertCount(1,$access->allowed($b,$staff));$this->assertCount(2,$access->allowed($b,$owner));
        $doc=app(BranchMembershipService::class)->submit($b,$owner,$staff->id,[(int)$main->branch_id,$id],false);
        $this->assertSame('Approved',$doc->approval_status);$this->assertCount(2,$access->allowed($b,$staff));$this->assertFalse($access->global($b,$staff));
        $this->assertNotSame($access->sessionKey($b,$owner),$access->sessionKey($b,$staff));
        $this->assertDatabaseCount('stock_movements',0);$this->assertDatabaseCount('journals',0);
    }
    public function test_branch_switch_rejects_foreign_or_unassigned_branch(): void
    {
        [$b,$owner,$staff,$main]=$this->tenant();[$id,$warehouse]=$this->secondary($b,$owner);$url='http://admin.'.$b->domain.'.'.config('saas.domain').'/branch-context/switch';
        $this->actingAs($staff,'business_admin')->post($url,['branch_id'=>$id])->assertForbidden();
        app(BranchMembershipService::class)->submit($b,$owner,$staff->id,[(int)$main->branch_id,$id],false);
        $this->actingAs($staff,'business_admin')->post($url,['branch_id'=>$id])->assertRedirect()->assertSessionHas(app(BranchAccess::class)->sessionKey($b,$staff),$id);
        $this->actingAs($staff,'business_admin')->post($url,['branch_id'=>999999])->assertForbidden();
    }
    public function test_transfer_moves_location_stock_not_business_total_and_primary_catalog_availability(): void
    {
        [$b,$owner,$staff,$main]=$this->tenant();[$id,$warehouse]=$this->secondary($b,$owner);
        $product=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'BR-RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);
        $v=Variant::create(['business_id'=>$b->id,'product_id'=>$product->id,'sku'=>'BR-RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        DB::transaction(fn()=>app(Inventory::class)->move($b,$v,10,'opening',70,'opening',$v->id));
        $data=['request_key'=>(string)Str::uuid(),'from_warehouse_id'=>$main->id,'to_warehouse_id'=>$warehouse->id,'variant_id'=>$v->id,'quantity'=>3];
        $doc=app(StockTransferService::class)->submit($b,$owner,$data);$this->assertSame('posted',$doc->posting_status);
        $this->assertEquals(10,$v->fresh()->stock);$this->assertEquals(7,app(PrimaryWarehouseAvailability::class)->quantity($b,$v->fresh()));
        request()->attributes->set('current_branch',app(BranchAccess::class)->active($b)->findOrFail($id));
        $this->assertEquals(3,app(BranchStockQuery::class)->variants($b,$owner)->findOrFail($v->id)->stock);
        $this->assertDatabaseCount('journals',0);
    }
    public function test_branch_conditions_and_unported_operations_are_fail_closed(): void
    {
        [$b,$owner,$staff,$main]=$this->tenant();[$id,$warehouse]=$this->secondary($b,$owner);$access=app(BranchAccess::class);
        $rules=app(ApprovalPolicyResolver::class)->normalize($b,Actions::TRANSFER,['from_branch_id'=>(string)$main->branch_id,'to_branch_id'=>(string)$id]);
        $this->assertTrue(app(ApprovalPolicyResolver::class)->matches(Actions::TRANSFER,$rules,['from_branch_id'=>(int)$main->branch_id,'to_branch_id'=>$id]));
        $this->assertFalse(app(ApprovalPolicyResolver::class)->matches(Actions::TRANSFER,$rules,['from_branch_id'=>$id,'to_branch_id'=>(int)$main->branch_id]));
        try{$access->assertBusinessWide($b,$staff);$this->fail('Restricted user gained global access.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
    }
}

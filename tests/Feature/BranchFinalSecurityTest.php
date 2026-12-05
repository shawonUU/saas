<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User};
use App\Models\Configurations\{Product,Supplier,Variant,Warehouse};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions,ApprovalPolicyResolver};
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,BranchMembershipService,DocumentLocation};
use App\Services\Public\Business\Admin\Finance\Expenses\NewExpense\ExpenseService;
use App\Services\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderService;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BranchFinalSecurityTest extends TestCase
{
    use RefreshDatabase;
    private function setupLocation(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $u=User::create(['name'=>'Owner','email'=>'branch-purchase-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$u->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>'Branch purchasing','domain'=>'branch-purchase','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $role=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $owner=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$role->id,'name'=>'Owner','email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $reviewerRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $ru=User::create(['name'=>'Reviewer','email'=>'branch-purchase-reviewer@test.local','approval_status'=>'Approved']);
        $reviewer=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$ru->id,'role_id'=>$reviewerRole->id,'name'=>$ru->name,'email'=>$ru->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $module=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','pending-approvals')->firstOrFail();
        BusinessUserAccess::create(['business_user_id'=>$reviewer->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
        $access=app(BranchAccess::class);$main=Warehouse::where('business_id',$b->id)->where('code','MAIN')->firstOrFail();
        $master=app(MasterDataApprovalService::class);
        $branch=$master->submit($b,$owner,'branch','create',['code'=>'OUTLET','name'=>'Outlet','name_bn'=>'আউটলেট','is_active'=>true]);
        $outlet=$access->active($b)->findOrFail($branch->record_id);
        $warehouse=$master->submit($b,$owner,'warehouse','create',['code'=>'OUTLET-WH','name'=>'Outlet Store','branch_id'=>$outlet->id,'is_active'=>true]);
        $warehouse=Warehouse::findOrFail($warehouse->record_id);
        $supplier=Supplier::create(['business_id'=>$b->id,'name'=>'Supplier','approval_status'=>'Approved']);
        $product=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'B-RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);
        $variant=Variant::create(['business_id'=>$b->id,'product_id'=>$product->id,'sku'=>'B-RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        return [$b,$owner,$reviewer,$main,$outlet,$warehouse,$supplier,$variant];
    }
    private function workflow(Business $b,BusinessUser $reviewer,string $menuSlug): void
    {
        $module=Module::where('slug','purchase')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug',$menuSlug)->firstOrFail();
        $workflow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'scope_key'=>'menu:'.$menu->id,'name'=>$menuSlug,'is_enabled'=>true]);
        $workflow->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
    }
    public function test_archived_approved_branch_does_not_restore_single_branch_fallback(): void
    {
        [$b,$owner,$staff,$main,$outlet]=$this->setupLocation();$access=app(BranchAccess::class);
        DB::table('branches')->where('id',$outlet->id)->update(['is_active'=>false]);
        $this->assertCount(1,$access->active($b)->get());$this->assertTrue($access->multiple($b));
        $this->assertCount(1,$access->allowed($b,$staff));
        try{$access->assertBusinessWide($b,$staff);$this->fail('Archived branch restored global access.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
    }
    public function test_cached_owner_role_cannot_grant_access_after_revocation(): void
    {
        [$b,$owner]=$this->setupLocation();$access=app(BranchAccess::class);$owner->load('role');
        $this->assertTrue($access->global($b,$owner));
        DB::table('business_roles')->where('id',$owner->role_id)->update(['is_owner'=>false]);
        $this->assertFalse($access->global($b,$owner));
    }
    public function test_inactive_member_cannot_use_previously_loaded_actor(): void
    {
        [$b,,$staff]=$this->setupLocation();$access=app(BranchAccess::class);
        DB::table('business_users')->where('id',$staff->id)->update(['is_active'=>false]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $access->allowed($b,$staff);
    }
    public function test_revoked_requester_create_permission_blocks_final_approval(): void
    {
        [$b,$owner,$staff,$main,,$warehouse,$supplier,$variant]=$this->setupLocation();
        $this->workflow($b,$owner,'purchase-orders');
        $module=Module::where('slug','purchase')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','purchase-orders')->firstOrFail();
        $grant=BusinessUserAccess::create(['business_user_id'=>$staff->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'can_view'=>true,'can_create'=>true,'approval_status'=>'Approved','is_active'=>true]);
        request()->attributes->set('current_branch',app(BranchAccess::class)->ensureDefault($b));
        $po=app(PurchaseOrderService::class)->createDraft($b,$staff,['request_key'=>(string)Str::uuid(),'intent'=>'submit','supplier_id'=>$supplier->id,'warehouse_id'=>$main->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>1,'cost'=>70]]]);
        $r=ApprovalRequest::where('business_id',$b->id)->where('subject_table','purchase_orders')->where('subject_id',(string)$po->id)->firstOrFail();
        $this->assertSame('create',$r->submission_permission);$grant->update(['can_create'=>false]);
        try{app(ApprovalEngine::class)->decide($b,$owner,$r->id,'Approved',null,1);$this->fail('Revoked requester permission accepted.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertSame('Pending',$r->fresh()->approval_status);$this->assertSame('submitted',$po->fresh()->status);$this->assertDatabaseCount('approval_decisions',0);$this->assertDatabaseCount('journals',0);$this->assertDatabaseCount('stock_movements',0);
    }
    public function test_stale_form_branch_is_rejected_before_controller(): void
    {
        [$b,$owner,,,$outlet]=$this->setupLocation();
        $url='http://admin.'.$b->domain.'.'.config('saas.domain').'/purchase/purchase-orders';
        $this->actingAs($owner,'business_admin')->postJson($url,['branch_context_id'=>$outlet->id])->assertUnprocessable()->assertJsonValidationErrors('branch_context_id');
        $this->assertDatabaseCount('purchase_orders',0);
    }
    public function test_unknown_routes_never_inherit_safe_prefix(): void
    {
        $p=\App\Services\Public\Business\Admin\Configurations\Branch\BranchRoutePolicy::class;
        $this->assertSame('personal',$p::classify('business.admin.approval.pending-approvals.decision'));
        $this->assertSame('legacy-primary',$p::classify('business.admin.approval.pending-approvals.future-unreviewed'));
        $this->assertSame('legacy-primary',$p::classify('business.admin.configurations.branch.future-unreviewed'));
        $this->assertSame('management',$p::classify('business.admin.settings.audit.activity-logs.record'));
        $this->assertSame('scoped',$p::classify('business.admin.purchase.receiving.store'));
    }
    public function test_integrity_scan_reports_mismatched_document_location_without_repair(): void
    {
        [$b,$owner,,$main,$outlet,,$supplier,$variant]=$this->setupLocation();
        $po=app(PurchaseOrderService::class)->createDraft($b,$owner,['request_key'=>(string)Str::uuid(),'supplier_id'=>$supplier->id,'warehouse_id'=>$main->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>1,'cost'=>70]]]);
        DB::table('purchase_orders')->where('id',$po->id)->update(['branch_id'=>$outlet->id]);
        $result=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchIntegrityCheck::class)->inspect();
        $this->assertContains('purchase_orders warehouse belongs to another branch: 1',$result['errors']);
        $this->assertDatabaseHas('purchase_orders',['id'=>$po->id,'branch_id'=>$outlet->id,'warehouse_id'=>$main->id]);
        $this->assertDatabaseCount('stock_movements',0);$this->assertDatabaseCount('journals',0);
    }
}

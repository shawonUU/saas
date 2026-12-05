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

class BranchPurchaseFinanceTest extends TestCase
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
    public function test_receipt_posts_to_saved_warehouse_even_if_approver_workspace_changes(): void
    {
        [$b,$owner,$reviewer,$main,$outlet,$warehouse,$supplier,$variant]=$this->setupLocation();
        app(BranchMembershipService::class)->submit($b,$owner,$reviewer->id,[(int)$main->branch_id,(int)$outlet->id],false);
        $this->workflow($b,$reviewer,'receiving');
        request()->attributes->set('current_branch',$outlet);
        $po=app(PurchaseOrderService::class)->createDraft($b,$owner,['request_key'=>(string)Str::uuid(),'intent'=>'submit','supplier_id'=>$supplier->id,'warehouse_id'=>$warehouse->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>10,'cost'=>70]]]);
        $this->assertSame('approved',$po->status);$this->assertDatabaseCount('stock_movements',0);
        $data=['request_key'=>(string)Str::uuid(),'items'=>[['id'=>$po->items()->first()->id,'quantity'=>10]],'pay_amount'=>100,'payment_method'=>'cash'];
        $doc=app(Purchases::class)->create($b,$data,$owner,$po->id);
        $this->assertSame('Pending',$doc->approval_status);$this->assertSame((int)$outlet->id,(int)$doc->branch_id);$this->assertDatabaseCount('journals',0);$this->assertDatabaseCount('payments',0);
        $this->assertSame($doc->id,app(Purchases::class)->create($b,$data,$owner,$po->id)->id);
        $request=ApprovalRequest::where('business_id',$b->id)->where('subject_table','purchases')->where('subject_id',(string)$doc->id)->firstOrFail();
        request()->attributes->set('current_branch',app(BranchAccess::class)->ensureDefault($b));
        app(ApprovalEngine::class)->decide($b,$reviewer,$request->id,'Approved',null,1);
        $this->assertSame('posted',$doc->fresh()->posting_status);
        $this->assertDatabaseHas('stock_movements',['business_id'=>$b->id,'source_type'=>'purchase','source_id'=>$doc->id,'warehouse_id'=>$warehouse->id,'quantity'=>10]);
        $this->assertDatabaseMissing('stock_movements',['source_type'=>'purchase','source_id'=>$doc->id,'warehouse_id'=>$main->id]);
        $this->assertDatabaseHas('journals',['business_id'=>$b->id,'source_type'=>'purchase','source_id'=>$doc->id,'branch_id'=>$outlet->id]);
        $this->assertDatabaseHas('payments',['business_id'=>$b->id,'reference_type'=>'purchase','reference_id'=>$doc->id,'branch_id'=>$outlet->id]);
        $this->assertEquals(0,app(DocumentLocation::class)->scope(Purchase::query(),$b,$owner)->count());
    }
    public function test_warehouse_from_another_branch_is_rejected(): void
    {
        [$b,$owner,,$main,$outlet,$warehouse,$supplier,$variant]=$this->setupLocation();
        request()->attributes->set('current_branch',$outlet);
        $this->expectException(ValidationException::class);
        app(PurchaseOrderService::class)->createDraft($b,$owner,['request_key'=>(string)Str::uuid(),'warehouse_id'=>$main->id,'supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>1,'cost'=>70]]]);
    }
    public function test_unassigned_user_cannot_review_an_outlet_document(): void
    {
        [$b,$owner,$reviewer,,$outlet,$warehouse,$supplier,$variant]=$this->setupLocation();
        $this->workflow($b,$reviewer,'receiving');request()->attributes->set('current_branch',$outlet);
        try{app(Purchases::class)->create($b,['request_key'=>(string)Str::uuid(),'warehouse_id'=>$warehouse->id,'supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>1,'cost'=>70]]],$owner);$this->fail('Unassigned approver accepted.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertDatabaseCount('purchases',0);$this->assertDatabaseCount('stock_movements',0);$this->assertDatabaseCount('journals',0);
    }
    public function test_expense_is_branch_attributed_without_changing_balanced_journal_rules(): void
    {
        [$b,$owner,,, $outlet]=$this->setupLocation();request()->attributes->set('current_branch',$outlet);
        $doc=app(ExpenseService::class)->submit($b,$owner,['request_key'=>(string)Str::uuid(),'description'=>'Outlet expense','amount'=>500,'method'=>'cash','expense_date'=>now()->toDateString()]);
        $this->assertSame('posted',$doc->posting_status);$this->assertEquals($outlet->id,$doc->branch_id);
        $journal=DB::table('journals')->where('business_id',$b->id)->where('source_type','expense')->where('source_id',$doc->id)->first();
        $this->assertEquals($outlet->id,$journal->branch_id);
        $this->assertEquals(500,DB::table('journal_lines')->where('journal_id',$journal->id)->sum('debit'));
        $this->assertEquals(500,DB::table('journal_lines')->where('journal_id',$journal->id)->sum('credit'));
    }
    public function test_purchase_and_expense_rules_use_branch_fields(): void
    {
        [$b,$owner,,, $outlet,$warehouse]=$this->setupLocation();$resolver=app(ApprovalPolicyResolver::class);
        $rules=$resolver->normalize($b,Actions::GRN,['branch_id'=>(string)$outlet->id,'warehouse_id'=>(string)$warehouse->id,'min_total'=>'100']);
        $this->assertTrue($resolver->matches(Actions::GRN,$rules,['branch_id'=>(int)$outlet->id,'warehouse_id'=>(int)$warehouse->id,'total'=>'100.00']));
        $this->assertFalse($resolver->matches(Actions::GRN,$rules,['branch_id'=>(int)$outlet->id,'warehouse_id'=>(int)$warehouse->id,'total'=>'99.00']));
        $this->assertContains('branch_id',$resolver->fields(Actions::EXPENSE));
    }
}

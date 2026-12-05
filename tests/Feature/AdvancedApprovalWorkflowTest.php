<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User};
use App\Models\Configurations\{Product,Supplier,Variant};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry,ApprovalPolicyResolver,ApprovalHistory};
use App\Services\Public\Business\Admin\Finance\Payments;
use App\Services\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderService;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdvancedApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>'doc-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>'Doc shop','domain'=>'doc-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $ownerRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $staffRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $maker=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$owner->id,'role_id'=>$ownerRole->id,'name'=>'Owner','email'=>$owner->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $approval=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$approval->id)->where('slug','pending-approvals')->firstOrFail();
        $approvers=[];
        foreach([1,2] as $n){
            $u=User::create(['name'=>'Reviewer '.$n,'email'=>'doc-review-'.$n.'@test.local','approval_status'=>'Approved']);
            $person=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$staffRole->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
            BusinessUserAccess::create(['business_user_id'=>$person->id,'module_id'=>$approval->id,'menu_id'=>$menu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
            $approvers[]=$person;
        }
        $supplier=Supplier::create(['business_id'=>$b->id,'name'=>'Supplier','approval_status'=>'Approved']);
        $product=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);
        $variant=Variant::create(['business_id'=>$b->id,'product_id'=>$product->id,'sku'=>'RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        return [$b,$maker,$approvers[0],$approvers[1],$supplier,$variant];
    }
    private function workflow(Business $b,string $menuSlug,array $people): ApprovalWorkflow
    {
        $module=Module::where('slug','purchase')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug',$menuSlug)->firstOrFail();
        $workflow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'scope_key'=>'menu:'.$menu->id,'name'=>$menuSlug,'is_enabled'=>true]);
        foreach($people as $i=>$person) $workflow->steps()->create(['business_id'=>$b->id,'step_order'=>$i+1,'approver_user_id'=>$person->id]);
        return $workflow;
    }
    private function conditional(Business $b,BusinessUser $person,array $rules,int $priority=100): ApprovalWorkflow
    {
        $registry=app(ApprovalActionRegistry::class);$scope=$registry->scope($registry::GRN);
        $w=ApprovalWorkflow::create($scope+['business_id'=>$b->id,'scope_key'=>'action:'.Str::uuid(),'action_key'=>$registry::GRN,'name'=>'Conditional GRN','is_enabled'=>true,'priority'=>$priority,'conditions'=>json_encode($rules),'sla_hours'=>1]);
        $w->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$person->id]);return $w;
    }
    private function receipt(Business $b,BusinessUser $maker,$supplier,$variant,int $qty): Purchase
    {return app(Purchases::class)->create($b,['request_key'=>(string)Str::uuid(),'supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>$qty,'cost'=>70]]],$maker);}
    public function test_amount_bounds_and_priority(): void
    {
        [$b,$maker,$first,$second,$supplier,$variant]=$this->fixture();$r=app(ApprovalActionRegistry::class);
        $high=$this->conditional($b,$first,['min_total'=>14000],200);$fallback=$this->conditional($b,$second,[],100);
        $this->assertSame($fallback->id,$r->workflowFor($b,$r::GRN,['total'=>'139.99'])->id);
        $this->assertSame($high->id,$r->workflowFor($b,$r::GRN,['total'=>'140.00'])->id);
        $receipt=$this->receipt($b,$maker,$supplier,$variant,2);$q=ApprovalRequest::where('subject_table','purchases')->where('subject_id',(string)$receipt->id)->firstOrFail();
        $this->assertSame($first->id,(int)$q->current_assignee_id);$this->assertNotNull($q->workflow_version_id);$this->assertDatabaseCount('stock_movements',0);
        app(ApprovalEngine::class)->decide($b,$first,$q->id,'Approved',null,1);$this->assertSame('posted',$receipt->fresh()->posting_status);$this->assertDatabaseCount('stock_movements',1);
    }
    public function test_equal_priority_overlap_fails_without_posting(): void
    {
        [$b,$maker,$first,$second,$supplier,$variant]=$this->fixture();$this->conditional($b,$first,[],100);$this->conditional($b,$second,['min_total'=>100],100);
        try{$this->receipt($b,$maker,$supplier,$variant,2);$this->fail('Ambiguous rule was accepted');}catch(ValidationException $e){$this->assertArrayHasKey('approval',$e->errors());}
        $this->assertDatabaseCount('purchases',0);$this->assertDatabaseCount('journals',0);
    }
    public function test_missing_condition_fact_fails_closed(): void
    {
        [$b,$maker,$first]=$this->fixture();$this->conditional($b,$first,['min_total'=>100]);$r=app(ApprovalActionRegistry::class);$this->expectException(ValidationException::class);$r->workflowFor($b,$r::GRN,[]);
    }
    public function test_workflow_update_keeps_existing_step_snapshot(): void
    {
        [$b,$maker,$first,$second,$supplier,$variant]=$this->fixture();$w=$this->conditional($b,$first,[]);$p=$this->receipt($b,$maker,$supplier,$variant,2);$q=ApprovalRequest::where('subject_id',(string)$p->id)->where('subject_table','purchases')->firstOrFail();$version=$q->workflow_version_id;
        $w->update(['version_no'=>2]);$w->steps()->update(['approver_user_id'=>$second->id]);app(ApprovalHistory::class)->version($b->id,$w->id,$maker->id);
        $this->assertSame($version,$q->fresh()->workflow_version_id);$this->assertSame([$first->id],app(ApprovalEngine::class)->steps($q));
        try{app(ApprovalEngine::class)->decide($b,$second,$q->id,'Approved',null,1);$this->fail('Changed workflow bypassed original reviewer');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        app(ApprovalEngine::class)->decide($b,$first,$q->id,'Approved',null,1);$this->assertSame('posted',$p->fresh()->posting_status);
    }
    public function test_owner_reassignment_retains_original_snapshot_and_notifies(): void
    {
        [$b,$maker,$first,$second,$supplier,$variant]=$this->fixture();$this->conditional($b,$first,[]);$p=$this->receipt($b,$maker,$supplier,$variant,2);$q=ApprovalRequest::where('subject_id',(string)$p->id)->where('subject_table','purchases')->firstOrFail();$engine=app(ApprovalEngine::class);
        $engine->reassign($b,$maker,$q->id,$second->id,'Original reviewer on leave',1,$first->id);$this->assertSame([$first->id],$engine->steps($q->fresh()));$this->assertSame($second->id,(int)$q->fresh()->current_assignee_id);$this->assertDatabaseCount('approval_task_reassignments',1);
        try{$engine->decide($b,$first,$q->id,'Approved',null,1);$this->fail('Former reviewer retained decision access');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $engine->decide($b,$second,$q->id,'Approved',null,1);$this->assertSame('posted',$p->fresh()->posting_status);$this->assertDatabaseHas('approval_events',['business_id'=>$b->id,'approval_request_id'=>$q->id,'recipient_id'=>$maker->id,'event_type'=>'approved']);
    }
    public function test_overdue_notice_is_deduplicated_without_posting(): void
    {
        [$b,$maker,$first,$second,$supplier,$variant]=$this->fixture();$this->conditional($b,$first,[]);$p=$this->receipt($b,$maker,$supplier,$variant,2);$q=ApprovalRequest::where('subject_id',(string)$p->id)->where('subject_table','purchases')->firstOrFail();$q->update(['step_due_at'=>now()->subHour()]);
        $this->artisan('approval:notify-overdue')->assertSuccessful();$this->artisan('approval:notify-overdue')->assertSuccessful();$this->assertSame(1,DB::table('approval_events')->where('approval_request_id',$q->id)->where('event_type','overdue')->count());$this->assertDatabaseCount('journals',0);$this->assertSame('Pending',$q->fresh()->approval_status);
    }
}

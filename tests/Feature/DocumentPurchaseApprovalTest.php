<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User};
use App\Models\Configurations\{Product,Supplier,Variant};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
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

class DocumentPurchaseApprovalTest extends TestCase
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
    private function queue(string $table,int $id): ApprovalRequest { return ApprovalRequest::where('subject_table',$table)->where('subject_id',(string)$id)->firstOrFail(); }
    private function noPosting(): void { $this->assertDatabaseCount('stock_movements',0);$this->assertDatabaseCount('journals',0);$this->assertDatabaseCount('payments',0); }
    public function test_po_and_receipt_use_separate_workflows_and_post_existing_receipt_once(): void
    {
        [$b,$maker,$first,$second,$supplier,$variant]=$this->fixture();
        $this->workflow($b,'purchase-orders',[$first,$second]);$this->workflow($b,'receiving',[$second]);
        $engine=app(ApprovalEngine::class);
        $po=app(PurchaseOrderService::class)->createDraft($b,$maker,['request_key'=>(string)Str::uuid(),'intent'=>'submit','supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>10,'cost'=>70]]]);
        $q=$this->queue('purchase_orders',$po->id);$this->assertSame('submitted',$po->status);$this->assertDatabaseCount('purchase_order_items',1);$this->noPosting();
        try { $engine->decide($b,$second,$q->id,'Approved',null,1);$this->fail('Out-of-order approval accepted'); } catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $engine->decide($b,$first,$q->id,'Approved',null,1);$this->assertSame('Pending',$q->fresh()->approval_status);$this->noPosting();
        $engine->decide($b,$second,$q->id,'Approved',null,2);$this->assertSame('approved',$po->fresh()->status);$this->noPosting();
        $data=['request_key'=>(string)Str::uuid(),'items'=>[['id'=>$po->items()->first()->id,'quantity'=>10]],'pay_amount'=>100,'payment_method'=>'cash'];
        $receipt=app(Purchases::class)->create($b,$data,$maker,$po->id);$same=app(Purchases::class)->create($b,$data,$maker,$po->id);
        $this->assertSame($receipt->id,$same->id);$this->assertSame('Pending',$receipt->approval_status);$this->assertDatabaseCount('purchases',1);$this->assertDatabaseCount('purchase_items',1);$this->assertEquals(0,$po->items()->first()->received_quantity);$this->assertEquals(0,$variant->fresh()->stock);$this->noPosting();$this->assertSame(0,Purchase::posted()->count());
        try { DB::transaction(fn()=>app(Payments::class)->payPurchase($b,$receipt,50,'cash'));$this->fail('Pending GRN paid'); } catch(ValidationException $e){$this->assertArrayHasKey('purchase',$e->errors());}
        $r=$this->queue('purchases',$receipt->id);$engine->decide($b,$second,$r->id,'Approved',null,1);
        $this->assertSame('posted',$receipt->fresh()->posting_status);$this->assertEquals(10,$variant->fresh()->stock);$this->assertEquals(10,$po->items()->first()->received_quantity);$this->assertSame('received',$po->fresh()->status);$this->assertEquals(100,$receipt->fresh()->paid);$this->assertDatabaseCount('purchases',1);$this->assertDatabaseCount('stock_movements',1);$this->assertDatabaseCount('journals',2);
        try { $engine->decide($b,$second,$r->id,'Approved',null,1);$this->fail('Duplicate final approval accepted'); } catch(ValidationException $e){$this->assertArrayHasKey('approval',$e->errors());}
        $this->assertDatabaseCount('stock_movements',1);$this->assertDatabaseCount('journals',2);
    }
    public function test_rejected_receipt_remains_visible_without_posting(): void
    {
        [$b,$maker,$first,,$supplier,$variant]=$this->fixture();$this->workflow($b,'receiving',[$first]);
        $receipt=app(Purchases::class)->create($b,['request_key'=>(string)Str::uuid(),'supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>2,'cost'=>70]]],$maker);
        app(ApprovalEngine::class)->decide($b,$first,$this->queue('purchases',$receipt->id)->id,'Rejected','Wrong quantity',1);
        $this->assertSame('Rejected',$receipt->fresh()->approval_status);$this->assertSame('not_posted',$receipt->fresh()->posting_status);$this->assertDatabaseCount('purchases',1);$this->noPosting();
    }
    public function test_no_workflow_posts_receipt_immediately(): void
    {
        [$b,$maker,,,$supplier,$variant]=$this->fixture();
        $receipt=app(Purchases::class)->create($b,['request_key'=>(string)Str::uuid(),'supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>2,'cost'=>70]]],$maker);
        $this->assertSame('Approved',$receipt->approval_status);$this->assertSame('posted',$receipt->posting_status);$this->assertEquals(2,$variant->fresh()->stock);$this->assertDatabaseCount('approval_requests',0);$this->assertDatabaseCount('journals',1);
    }
    public function test_changed_document_cannot_be_approved(): void
    {
        [$b,$maker,$first,,$supplier,$variant]=$this->fixture();$this->workflow($b,'receiving',[$first]);
        $receipt=app(Purchases::class)->create($b,['request_key'=>(string)Str::uuid(),'supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>2,'cost'=>70]]],$maker);
        $receipt->items()->first()->update(['quantity'=>3]);$q=$this->queue('purchases',$receipt->id);
        try { app(ApprovalEngine::class)->decide($b,$first,$q->id,'Approved',null,1);$this->fail('Modified receipt approved'); } catch(ValidationException $e){$this->assertArrayHasKey('approval',$e->errors());}
        $this->assertSame('Pending',$q->fresh()->approval_status);$this->assertDatabaseCount('approval_decisions',0);$this->noPosting();
    }
}

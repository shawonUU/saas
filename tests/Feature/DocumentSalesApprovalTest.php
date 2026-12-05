<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User};
use App\Models\Configurations\{Product,Variant};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Sales\Orders\{Sales,SalesOrderApprovalService,SaleCancellationApprovalService,CancelSale};
use App\Services\Public\Business\Admin\Sales\Pos\RetailSaleApprovalService;
use App\Services\Public\Business\Admin\Sales\Returns\{SalesReturnApprovalService,SaleRefundApprovalService};
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DocumentSalesApprovalTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>'fin-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','retail')->value('id'),'name'=>'Sales shop','domain'=>'fin-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $ownerRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $staffRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $maker=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$owner->id,'role_id'=>$ownerRole->id,'name'=>'Owner','email'=>$owner->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $approval=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$approval->id)->where('slug','pending-approvals')->firstOrFail();
        $approvers=[];
        foreach([1,2] as $n){
            $u=User::create(['name'=>'Reviewer '.$n,'email'=>'fin-review-'.$n.'@test.local','approval_status'=>'Approved']);
            $person=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$staffRole->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
            BusinessUserAccess::create(['business_user_id'=>$person->id,'module_id'=>$approval->id,'menu_id'=>$menu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
            $approvers[]=$person;
        }
        $customer=\App\Models\BusinessCustomer::create(['business_id'=>$b->id,'user_id'=>$owner->id,'name'=>'Test customer','email'=>'buyer@tests.local','approval_status'=>'Approved']);
        $product=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true]);
        $variant=Variant::create(['business_id'=>$b->id,'product_id'=>$product->id,'sku'=>'RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true]);
        DB::transaction(fn()=>app(\App\Services\Public\Business\Admin\Inventory\Movements\Inventory::class)->move($b,$variant,10,'opening',70,'opening',$variant->id));
        return [$b,$maker,$approvers[0],$approvers[1],$customer,$variant];
    }
    private function workflow(Business $b,string $menuSlug,array $people): ApprovalWorkflow
    {
        $module=Module::where('slug','sales')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug',$menuSlug)->firstOrFail();
        $workflow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'child_menu_id'=>null,'scope_key'=>'menu:'.$menu->id,'name'=>$menuSlug,'is_enabled'=>true]);
        foreach($people as $i=>$person)$workflow->steps()->create(['business_id'=>$b->id,'step_order'=>$i+1,'approver_user_id'=>$person->id]);
        return $workflow;
    }
    private function queue($document): ApprovalRequest { return ApprovalRequest::where('business_id',$document->business_id)->where('subject_table',$document->getTable())->where('subject_id',(string)$document->id)->firstOrFail(); }
    private function key(): string { return (string)Str::uuid(); }
    private function rejected(callable $fn,string $field): void
    {
        try { $fn();$this->fail('Expected validation failure: '.$field); }
        catch(ValidationException $e){$this->assertArrayHasKey($field,$e->errors());}
    }
    private function approve($b,$actor,$document,int $step=1): void { app(ApprovalEngine::class)->decide($b,$actor,$this->queue($document)->id,'Approved',null,$step); }
    private function balanced(Business $b,string $type,int $id,float $amount): void
    {
        $journal=DB::table('journals')->where('business_id',$b->id)->where('source_type',$type)->where('source_id',$id)->first();$this->assertNotNull($journal);
        $this->assertEquals($amount,DB::table('journal_lines')->where('journal_id',$journal->id)->sum('debit'));
        $this->assertEquals($amount,DB::table('journal_lines')->where('journal_id',$journal->id)->sum('credit'));
    }
    private function saleData($customer,$variant,array $extra=[]): array
    {return array_replace(['request_key'=>$this->key(),'customer_id'=>$customer->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>2]],'pay_amount'=>0],$extra);}
    public function test_sales_document_and_lines_exist_before_multistep_approval_and_post_once(): void
    {
        [$b,$maker,$first,$second,$customer,$variant]=$this->fixture();$this->workflow($b,'orders',[$first,$second]);
        $service=app(SalesOrderApprovalService::class);$data=$this->saleData($customer,$variant);$order=$service->submit($b,$maker,$data);
        $this->assertSame('draft',$order->status);$this->assertSame('Pending',$order->approval_status);$this->assertDatabaseCount('orders',1);$this->assertDatabaseCount('order_items',1);
        $this->assertEquals(10,$variant->fresh()->stock);$this->assertDatabaseCount('journals',0);$this->assertDatabaseCount('payments',0);
        $this->assertSame($order->id,$service->submit($b,$maker,$data)->id);
        $this->rejected(fn()=>$service->submit($b,$maker,array_replace($data,['discount'=>5])),'request_key');
        $this->rejected(fn()=>app(Sales::class)->create($b,$data),'approval');
        $this->approve($b,$first,$order);$this->assertEquals(10,$variant->fresh()->stock);$this->assertSame('Pending',$order->fresh()->approval_status);
        $this->approve($b,$second,$order,2);$this->assertSame('confirmed',$order->fresh()->status);$this->assertSame('posted',$order->fresh()->posting_status);$this->assertSame('Approved',$order->fresh()->approval_status);$this->assertEquals(8,$variant->fresh()->stock);
        $this->balanced($b,'order',$order->id,340);$this->assertDatabaseCount('orders',1);$this->assertDatabaseCount('order_items',1);
        $this->rejected(fn()=>$this->approve($b,$second,$order,2),'approval');$this->assertDatabaseCount('journals',1);
    }
    public function test_rejection_and_changed_price_cannot_post_sale(): void
    {
        [$b,$maker,$first,,$customer,$variant]=$this->fixture();$this->workflow($b,'orders',[$first]);$service=app(SalesOrderApprovalService::class);
        $order=$service->submit($b,$maker,$this->saleData($customer,$variant));app(ApprovalEngine::class)->decide($b,$first,$this->queue($order)->id,'Rejected','No',1);
        $this->assertSame('Rejected',$order->fresh()->approval_status);$this->assertSame('not_posted',$order->fresh()->posting_status);
        $order=$service->submit($b,$maker,$this->saleData($customer,$variant));$variant->update(['price'=>110]);$this->rejected(fn()=>$this->approve($b,$first,$order),'approval');
        $this->assertSame('Pending',$order->fresh()->approval_status);$this->assertEquals(10,$variant->fresh()->stock);$this->assertDatabaseCount('journals',0);
    }
    public function test_retail_no_workflow_full_payment_posts_but_pending_sale_requires_due(): void
    {
        [$b,$maker,$first,,$customer,$variant]=$this->fixture();$service=app(RetailSaleApprovalService::class);
        $data=$this->saleData($customer,$variant,['expected_total'=>200,'payment_mode'=>'full','tendered'=>200,'payment_method'=>'cash']);
        $order=$service->submit($b,$maker,$data);$this->assertSame('posted',$order->posting_status);$this->assertEquals(200,$order->paid);$this->assertDatabaseCount('payments',1);
        $this->workflow($b,'retail-pos',[$first]);$data['request_key']=$this->key();$this->rejected(fn()=>$service->submit($b,$maker,$data),'payment_mode');
        $data['payment_mode']='due';$data['tendered']=0;$pending=$service->submit($b,$maker,$data);$this->assertSame('Pending',$pending->approval_status);$this->assertEquals(8,$variant->fresh()->stock);
        $this->approve($b,$first,$pending);$this->assertEquals(6,$variant->fresh()->stock);$this->assertEquals(0,$pending->fresh()->paid);$this->assertDatabaseCount('payments',1);
    }
    public function test_return_and_refund_preserve_existing_rows_until_each_final_approval(): void
    {
        [$b,$maker,$first,,$customer,$variant]=$this->fixture();$order=app(SalesOrderApprovalService::class)->submit($b,$maker,$this->saleData($customer,$variant,['pay_amount'=>200,'payment_method'=>'cash']));
        $this->workflow($b,'returns',[$first]);$service=app(SalesReturnApprovalService::class);
        $return=$service->submit($b,$maker,['request_key'=>$this->key(),'order_id'=>$order->id,'items'=>[['order_item_id'=>$order->items()->firstOrFail()->id,'quantity'=>1]]]);
        $this->assertSame('Pending',$return->approval_status);$this->assertDatabaseCount('return_items',1);$this->assertEquals(0,$order->fresh()->credited);$this->assertEquals(8,$variant->fresh()->stock);$this->assertEquals(0,\App\Models\Public\Business\Admin\Sales\Returns\SaleReturn::where('business_id',$b->id)->posted()->sum('amount'));
        $this->approve($b,$first,$return);$this->assertEquals(100,$order->fresh()->credited);$this->assertEquals(9,$variant->fresh()->stock);$this->assertSame('posted',$return->fresh()->posting_status);
        $refund=app(SaleRefundApprovalService::class)->submit($b,$maker,['request_key'=>$this->key(),'return_id'=>$return->id,'amount'=>100,'method'=>'cash']);
        $this->assertSame('Pending',$refund->approval_status);$this->assertEquals(0,$return->fresh()->refunded);$this->assertDatabaseCount('payments',1);
        $this->approve($b,$first,$refund);$this->assertEquals(100,$return->fresh()->refunded);$this->assertDatabaseCount('payments',2);$this->assertSame('posted',$refund->fresh()->posting_status);
    }
    public function test_cancellation_instruction_does_not_reverse_until_approved(): void
    {
        [$b,$maker,$first,,$customer,$variant]=$this->fixture();$order=app(SalesOrderApprovalService::class)->submit($b,$maker,$this->saleData($customer,$variant));
        $this->workflow($b,'orders',[$first]);$service=app(SaleCancellationApprovalService::class);$data=['request_key'=>$this->key(),'order_id'=>$order->id,'reason'=>'Customer cancelled'];$instruction=$service->submit($b,$maker,$data);
        $this->assertSame('Pending',$instruction->approval_status);$this->assertSame('confirmed',$order->fresh()->status);$this->assertEquals(8,$variant->fresh()->stock);
        $this->rejected(fn()=>app(CancelSale::class)->cancel($b,$order),'approval');$this->approve($b,$first,$instruction);
        $this->assertSame('cancelled',$order->fresh()->status);$this->assertEquals(10,$variant->fresh()->stock);$this->balanced($b,'order_cancel',$order->id,340);
        $this->assertSame($instruction->id,$service->submit($b,$maker,$data)->id);$this->assertDatabaseCount('sales_action_requests',1);
    }
    public function test_pending_document_cannot_write_stock_directly(): void
    {
        [$b,$maker,$first,,$customer,$variant]=$this->fixture();$this->workflow($b,'orders',[$first]);$order=app(SalesOrderApprovalService::class)->submit($b,$maker,$this->saleData($customer,$variant));
        $this->rejected(fn()=>DB::transaction(fn()=>app(\App\Services\Public\Business\Admin\Inventory\Movements\Inventory::class)->move($b,$variant,-1,'sale',70,'order',$order->id)),'approval');
        $this->assertEquals(10,$variant->fresh()->stock);
    }
}

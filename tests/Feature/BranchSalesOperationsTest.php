<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User};
use App\Models\Configurations\{Product,Variant,Warehouse,Supplier};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions,ApprovalPolicyResolver};
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,BranchMembershipService,SalesLocation};
use App\Services\Public\Business\Admin\Inventory\Movements\{Inventory,StockTransfer\StockTransferService};
use App\Services\Public\Business\Admin\Finance\Receivables\Collections\CustomerCollectionService;
use App\Services\Public\Business\Admin\Finance\Payables\VendorPayments\VendorPaymentService;
use App\Services\Public\Business\Admin\Finance\Payments;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Sales\Orders\{Sales,SalesOrderApprovalService,SaleCancellationApprovalService,CancelSale};
use App\Services\Public\Business\Admin\Sales\Pos\RetailSaleApprovalService;
use App\Services\Public\Business\Admin\Sales\Returns\{SalesReturnApprovalService,SaleRefundApprovalService};
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BranchSalesOperationsTest extends TestCase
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
        $product=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);
        $variant=Variant::create(['business_id'=>$b->id,'product_id'=>$product->id,'sku'=>'RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        DB::transaction(fn()=>app(\App\Services\Public\Business\Admin\Inventory\Movements\Inventory::class)->move($b,$variant,10,'opening',70,'opening',$variant->id));
        $access=app(BranchAccess::class);$main=app(Inventory::class)->main($b);$primary=$access->ensureDefault($b);
        $master=app(MasterDataApprovalService::class);
        $branch=$master->submit($b,$maker,'branch','create',['code'=>'OUTLET','name'=>'Outlet','name_bn'=>'আউটলেট','is_active'=>true]);
        $outlet=$access->active($b)->findOrFail($branch->record_id);
        $request=$master->submit($b,$maker,'warehouse','create',['code'=>'OUTLET-WH','name'=>'Outlet warehouse','branch_id'=>$outlet->id,'is_active'=>true]);
        $warehouse=Warehouse::findOrFail($request->record_id);
        app(StockTransferService::class)->submit($b,$maker,['request_key'=>(string)Str::uuid(),'from_warehouse_id'=>$main->id,'to_warehouse_id'=>$warehouse->id,'variant_id'=>$variant->id,'quantity'=>4]);
        app(BranchMembershipService::class)->submit($b,$maker,$approvers[0]->id,[(int)$primary->id,(int)$outlet->id],false);
        return [$b,$maker,$approvers[0],$approvers[1],$customer,$variant,$primary,$outlet,$main,$warehouse];
    }
    private function workflow(Business $business,string $menuSlug,array $reviewers,?string $action=null,array $conditions=[]): void
    {
        $module=Module::where('slug','sales')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug',$menuSlug)->firstOrFail();
        $w=ApprovalWorkflow::create(['business_id'=>$business->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'scope_key'=>$action?'action:'.Str::uuid():'menu:'.$menu->id,'action_key'=>$action,'conditions'=>json_encode($conditions),'priority'=>100,'name'=>'Sale review','is_enabled'=>true]);
        foreach($reviewers as $i=>$person)$w->steps()->create(['business_id'=>$business->id,'step_order'=>$i+1,'approver_user_id'=>$person->id]);
    }
    private function data($customer,$variant,$warehouse,array $extra=[]): array
    {return array_replace(['request_key'=>(string)Str::uuid(),'customer_id'=>$customer->id,'warehouse_id'=>$warehouse->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>2]],'pay_amount'=>0],$extra);}
    private function approval($doc): ApprovalRequest
    {return ApprovalRequest::where('business_id',$doc->business_id)->where('subject_table',$doc->getTable())->where('subject_id',(string)$doc->id)->firstOrFail();}
    private function stock($b,$variant,$warehouse): float
    {return (float)DB::table('warehouse_stocks')->where('business_id',$b->id)->where('variant_id',$variant->id)->where('warehouse_id',$warehouse->id)->value('quantity');}
    private function failValidation(callable $callback,string $field): void
    {try{$callback();$this->fail('Expected validation error: '.$field);}catch(ValidationException $e){$this->assertArrayHasKey($field,$e->errors());}}
    public function test_approval_posts_to_original_outlet_even_after_switch_and_retry(): void
    {
        [$b,$maker,$first,,$customer,$variant,$primary,$outlet,$main,$warehouse]=$this->fixture();
        $conditions=app(ApprovalPolicyResolver::class)->normalize($b,Actions::SALE,['branch_id'=>$outlet->id,'warehouse_id'=>$warehouse->id,'min_total'=>'100']);
        $this->workflow($b,'orders',[$first],Actions::SALE,$conditions);
        request()->attributes->set('current_branch',$outlet);$service=app(SalesOrderApprovalService::class);$data=$this->data($customer,$variant,$warehouse);
        $order=$service->submit($b,$maker,$data);
        $this->assertSame('Pending',$order->approval_status);$this->assertEquals($outlet->id,$order->branch_id);$this->assertEquals($warehouse->id,$order->warehouse_id);
        $this->assertEquals(4,$this->stock($b,$variant,$warehouse));$this->assertEquals(6,$this->stock($b,$variant,$main));
        $this->assertDatabaseCount('journals',0);$this->assertSame($order->id,$service->submit($b,$maker,$data)->id);
        request()->attributes->set('current_branch',$primary);app(ApprovalEngine::class)->decide($b,$first,$this->approval($order)->id,'Approved',null,1);
        $this->assertSame('posted',$order->fresh()->posting_status);$this->assertEquals(2,$this->stock($b,$variant,$warehouse));$this->assertEquals(6,$this->stock($b,$variant,$main));
        $this->assertDatabaseHas('journals',['business_id'=>$b->id,'source_type'=>'order','source_id'=>$order->id,'branch_id'=>$outlet->id]);
        $this->assertEquals(0,app(SalesLocation::class)->scope(Order::query(),$b,$maker)->whereKey($order->id)->count());
        $this->failValidation(fn()=>$service->submit($b,$maker,$data),'warehouse_id');
    }
    public function test_retail_pos_uses_warehouse_stock_and_tags_full_payment(): void
    {
        [$b,$maker,,,$customer,$variant,,$outlet,$main,$warehouse]=$this->fixture();request()->attributes->set('current_branch',$outlet);
        $service=app(RetailSaleApprovalService::class);$data=$this->data($customer,$variant,$warehouse,['expected_total'=>200,'payment_mode'=>'full','tendered'=>200,'payment_method'=>'cash']);
        $this->failValidation(fn()=>$service->submit($b,$maker,array_replace($data,['warehouse_id'=>$main->id])),'warehouse_id');
        $this->failValidation(fn()=>$service->submit($b,$maker,array_replace($data,['items'=>[['variant_id'=>$variant->id,'quantity'=>5]],'expected_total'=>500,'tendered'=>500])),'stock');
        $order=$service->submit($b,$maker,$data);$this->assertSame('posted',$order->posting_status);$this->assertEquals(200,$order->paid);
        $this->assertDatabaseHas('payments',['business_id'=>$b->id,'reference_type'=>'order','reference_id'=>$order->id,'branch_id'=>$outlet->id]);
        $this->assertEquals(2,$this->stock($b,$variant,$warehouse));$this->assertEquals(6,$this->stock($b,$variant,$main));
    }
    public function test_unassigned_approver_and_staff_cannot_access_outlet_orders(): void
    {
        [$b,$maker,,$unassigned,$customer,$variant,$primary,$outlet,,$warehouse]=$this->fixture();request()->attributes->set('current_branch',$outlet);
        $this->workflow($b,'orders',[$unassigned]);
        try{app(SalesOrderApprovalService::class)->submit($b,$maker,$this->data($customer,$variant,$warehouse));$this->fail('Unassigned approver accepted.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertDatabaseCount('orders',0);$this->assertDatabaseCount('journals',0);
        DB::table('approval_workflows')->where('business_id',$b->id)->where('name','Sale review')->update(['is_enabled'=>false]);
        $order=app(SalesOrderApprovalService::class)->submit($b,$maker,$this->data($customer,$variant,$warehouse));
        request()->attributes->set('current_branch',$primary);
        $this->assertEquals(0,app(SalesLocation::class)->scope(Order::query(),$b,$unassigned)->whereKey($order->id)->count());
    }
    public function test_return_refund_and_cancellation_keep_original_warehouse(): void
    {
        [$b,$maker,,,$customer,$variant,$primary,$outlet,$main,$warehouse]=$this->fixture();request()->attributes->set('current_branch',$outlet);
        $service=app(SalesOrderApprovalService::class);$order=$service->submit($b,$maker,$this->data($customer,$variant,$warehouse,['pay_amount'=>200,'payment_method'=>'cash']));
        $return=app(SalesReturnApprovalService::class)->submit($b,$maker,['request_key'=>(string)Str::uuid(),'order_id'=>$order->id,'items'=>[['order_item_id'=>$order->items()->firstOrFail()->id,'quantity'=>1]]]);
        $this->assertSame('posted',$return->posting_status);$this->assertEquals(3,$this->stock($b,$variant,$warehouse));
        $refund=app(SaleRefundApprovalService::class)->submit($b,$maker,['request_key'=>(string)Str::uuid(),'return_id'=>$return->id,'amount'=>100,'method'=>'cash']);
        $this->assertSame('posted',$refund->posting_status);$this->assertDatabaseHas('payments',['business_id'=>$b->id,'reference_type'=>'return','reference_id'=>$return->id,'branch_id'=>$outlet->id]);
        $other=$service->submit($b,$maker,$this->data($customer,$variant,$warehouse));$this->failValidation(fn()=>app(CancelSale::class)->cancel($b,$other),'approval');
        $cancel=app(SaleCancellationApprovalService::class)->submit($b,$maker,['request_key'=>(string)Str::uuid(),'order_id'=>$other->id,'reason'=>'Test cancellation']);
        $this->assertSame('posted',$cancel->posting_status);$this->assertSame('cancelled',$other->fresh()->status);$this->assertEquals(3,$this->stock($b,$variant,$warehouse));$this->assertEquals(6,$this->stock($b,$variant,$main));
    }
    public function test_collection_requires_branch_document_and_preserves_ledger_location(): void
    {
        [$b,$maker,,,$customer,$variant,$primary,$outlet,,$warehouse]=$this->fixture();request()->attributes->set('current_branch',$outlet);
        $order=app(SalesOrderApprovalService::class)->submit($b,$maker,$this->data($customer,$variant,$warehouse));
        $this->failValidation(fn()=>app(Payments::class)->payOrder($b,$order,50,'cash'),'approval');
        $service=app(CustomerCollectionService::class);$data=['request_key'=>(string)Str::uuid(),'document_id'=>$order->id,'amount'=>50,'method'=>'cash'];
        $instruction=$service->submit($b,$maker,$data);$this->assertSame('posted',$instruction->posting_status);$this->assertEquals(50,$order->fresh()->paid);
        $this->assertDatabaseHas('payments',['id'=>$instruction->posted_payment_id,'reference_id'=>$order->id,'branch_id'=>$outlet->id]);
        $this->assertDatabaseHas('journals',['source_type'=>'payment','source_id'=>$instruction->posted_payment_id,'branch_id'=>$outlet->id]);
        $this->assertSame($instruction->id,$service->submit($b,$maker,$data)->id);
        request()->attributes->set('current_branch',$primary);
        try{$service->submit($b,$maker,array_replace($data,['request_key'=>(string)Str::uuid()]));$this->fail('Cross-branch collection accepted.');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}
    }
    public function test_vendor_payment_uses_original_receipt_branch(): void
    {
        [$b,$maker,,,$customer,$variant,,$outlet,,$warehouse]=$this->fixture();request()->attributes->set('current_branch',$outlet);
        $supplier=Supplier::create(['business_id'=>$b->id,'name'=>'Supplier','approval_status'=>'Approved']);
        $purchase=app(Purchases::class)->create($b,['request_key'=>(string)Str::uuid(),'supplier_id'=>$supplier->id,'warehouse_id'=>$warehouse->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>2,'cost'=>70]]],$maker);
        $doc=app(VendorPaymentService::class)->submit($b,$maker,['request_key'=>(string)Str::uuid(),'document_id'=>$purchase->id,'amount'=>50,'method'=>'cash']);
        $this->assertSame('posted',$doc->posting_status);$this->assertEquals($outlet->id,$doc->branch_id);
        $this->assertDatabaseHas('payments',['id'=>$doc->posted_payment_id,'reference_type'=>'purchase','reference_id'=>$purchase->id,'branch_id'=>$outlet->id]);
    }
}

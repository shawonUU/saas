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
use App\Services\Public\Business\Admin\Configurations\Products\{BranchCatalogPricing,BranchCatalogApprovalService};
use App\Services\Public\Business\Admin\Sales\Pos\PosService;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantOrderPricing;

class BranchCatalogPricingTest extends TestCase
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
    private function select($branch): void {request()->attributes->set('current_branch',$branch);}
    private function change($b,$maker,$branch,$variant,array $values): object
    {
        $this->select($branch);$service=app(BranchCatalogApprovalService::class);
        return $service->submit($b,$maker,(int)$branch->id,(int)$variant->id,$values,$service->version($service->state($b,(int)$branch->id,$variant->fresh('product'))));
    }
    private function workflow($b,$reviewer,$outlet): void
    {
        $scope=app(Actions::class)->scope(Actions::BRANCH_CATALOG);
        $w=ApprovalWorkflow::create($scope+['business_id'=>$b->id,'scope_key'=>'action:'.Str::uuid(),'action_key'=>Actions::BRANCH_CATALOG,'conditions'=>json_encode(app(ApprovalPolicyResolver::class)->normalize($b,Actions::BRANCH_CATALOG,['branch_id'=>$outlet->id])),'priority'=>100,'name'=>'Branch prices','is_enabled'=>true]);
        $w->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
    }
    private function approval($doc): ApprovalRequest {return ApprovalRequest::where('business_id',$doc->business_id)->where('subject_table','branch_variant_requests')->where('subject_id',(string)$doc->id)->firstOrFail();}
    public function test_inheritance_and_override_do_not_change_business_catalog(): void
    {
        [$b,$maker,,,,$variant,$main,$outlet]=$this->fixture();$pricing=app(BranchCatalogPricing::class);
        $this->assertSame(100.0,$pricing->price($b,$variant,(int)$outlet->id));
        $this->assertSame('Approved',$this->change($b,$maker,$outlet,$variant,['available'=>true,'price'=>'125.00'])->approval_status);
        $this->assertSame(125.0,$pricing->price($b,$variant,(int)$outlet->id));$this->assertSame(100.0,$pricing->price($b,$variant,(int)$main->id));$this->assertEquals(100,$variant->fresh()->price);
        $this->change($b,$maker,$outlet,$variant,['available'=>true,'reset'=>true]);$this->assertSame(100.0,$pricing->price($b,$variant,(int)$outlet->id));$this->assertDatabaseCount('branch_variant_settings',0);
    }
    public function test_pending_rejection_and_final_approval_preserve_other_branches(): void
    {
        [$b,$maker,$reviewer,,,$variant,$main,$outlet]=$this->fixture();$pricing=app(BranchCatalogPricing::class);$this->workflow($b,$reviewer,$outlet);
        $doc=$this->change($b,$maker,$outlet,$variant,['available'=>true,'price'=>'140.00']);$this->assertSame('Pending',$doc->approval_status);$this->assertSame(100.0,$pricing->price($b,$variant,(int)$outlet->id));
        app(ApprovalEngine::class)->decide($b,$reviewer,$this->approval($doc)->id,'Rejected','Keep old price',1);$this->assertSame(100.0,$pricing->price($b,$variant,(int)$outlet->id));
        $doc=$this->change($b,$maker,$outlet,$variant,['available'=>true,'price'=>'130.00']);$this->select($main);app(ApprovalEngine::class)->decide($b,$reviewer,$this->approval($doc)->id,'Approved',null,1);
        $this->assertSame(130.0,$pricing->price($b,$variant,(int)$outlet->id));$this->assertSame(100.0,$pricing->price($b,$variant,(int)$main->id));
    }
    public function test_pos_quote_and_document_post_use_same_local_price(): void
    {
        [$b,$maker,,,$customer,$variant,,$outlet,,$warehouse]=$this->fixture();$this->change($b,$maker,$outlet,$variant,['available'=>true,'price'=>'125.00']);
        $data=['request_key'=>(string)Str::uuid(),'customer_id'=>$customer->id,'warehouse_id'=>$warehouse->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>2]],'expected_total'=>250,'payment_mode'=>'due','tendered'=>0,'payment_method'=>'cash'];
        $this->assertEquals(250,app(PosService::class)->quote($b,$data)['total']);$order=app(RetailSaleApprovalService::class)->submit($b,$maker,$data);
        $this->assertSame('posted',$order->posting_status);$this->assertEquals(250,$order->total);$this->assertEquals(125,$order->items()->firstOrFail()->price);$this->assertEquals(100,$variant->fresh()->price);
    }
    public function test_disabled_variant_rejected_even_if_request_bypasses_ui(): void
    {
        [$b,$maker,,,$customer,$variant,,$outlet,,$warehouse]=$this->fixture();$this->change($b,$maker,$outlet,$variant,['available'=>false]);
        $this->assertCount(0,app(BranchCatalogPricing::class)->visible($b,(int)$outlet->id,Variant::whereKey($variant->id)->get()));
        $this->expectException(ValidationException::class);
        app(SalesOrderApprovalService::class)->submit($b,$maker,['request_key'=>(string)Str::uuid(),'customer_id'=>$customer->id,'warehouse_id'=>$warehouse->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>1]],'pay_amount'=>0]);
    }
    public function test_restaurant_quote_uses_branch_price(): void
    {
        [$b,$maker,,,,$variant,$main,$outlet]=$this->fixture();$this->change($b,$maker,$outlet,$variant,['available'=>true,'price'=>'135.00']);
        $pricing=app(RestaurantOrderPricing::class);$data=['items'=>[['variant_id'=>$variant->id,'quantity'=>1]]];
        $this->assertEquals(135,$pricing->quote($b,$data,null,(int)$outlet->id)['total']);$this->assertEquals(100,$pricing->quote($b,$data,null,(int)$main->id)['total']);
    }
    public function test_stale_version_and_unassigned_branch_are_blocked(): void
    {
        [$b,$maker,,$reviewer,,$variant,,$outlet]=$this->fixture();$this->select($outlet);$s=app(BranchCatalogApprovalService::class);$v=$s->version($s->state($b,(int)$outlet->id,$variant->fresh('product')));
        $this->change($b,$maker,$outlet,$variant,['available'=>true,'price'=>'125.00']);
        try{$s->submit($b,$maker,(int)$outlet->id,(int)$variant->id,['available'=>true,'price'=>'130.00'],$v);$this->fail('Stale version accepted.');}catch(ValidationException $e){$this->assertArrayHasKey('branch_catalog',$e->errors());}
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);$s->submit($b,$reviewer,(int)$outlet->id,(int)$variant->id,['available'=>false],$v);
    }
    public function test_affected_pending_sale_blocks_price_change_until_resolved(): void
    {
        [$b,$maker,$reviewer,,$customer,$variant,,$outlet,,$warehouse]=$this->fixture();$this->select($outlet);
        $scope=app(Actions::class)->scope(Actions::SALE);
        $w=ApprovalWorkflow::create($scope+['business_id'=>$b->id,'scope_key'=>'action:'.Str::uuid(),'action_key'=>Actions::SALE,'conditions'=>'[]','priority'=>100,'name'=>'Sale review','is_enabled'=>true]);
        $w->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
        $order=app(SalesOrderApprovalService::class)->submit($b,$maker,['request_key'=>(string)Str::uuid(),'customer_id'=>$customer->id,'warehouse_id'=>$warehouse->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>1]],'pay_amount'=>0]);
        $this->assertSame('Pending',$order->approval_status);
        try{$this->change($b,$maker,$outlet,$variant,['available'=>true,'price'=>'150.00']);$this->fail('Price changed while sale was pending.');}catch(ValidationException $e){$this->assertArrayHasKey('branch_catalog',$e->errors());}
        $this->assertDatabaseCount('branch_variant_settings',0);$this->assertDatabaseCount('branch_variant_requests',0);
    }
    public function test_stale_pos_quote_cannot_post_at_changed_price(): void
    {
        [$b,$maker,,,$customer,$variant,,$outlet,,$warehouse]=$this->fixture();$this->change($b,$maker,$outlet,$variant,['available'=>true,'price'=>'125.00']);
        try{app(RetailSaleApprovalService::class)->submit($b,$maker,['request_key'=>(string)Str::uuid(),'customer_id'=>$customer->id,'warehouse_id'=>$warehouse->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>1]],'expected_total'=>100,'payment_mode'=>'due','tendered'=>0,'payment_method'=>'cash']);$this->fail('Stale quote was accepted.');}catch(ValidationException $e){$this->assertArrayHasKey('expected_total',$e->errors());}
        $this->assertDatabaseCount('orders',0);
    }
}

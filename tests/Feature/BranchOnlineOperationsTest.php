<?php
namespace Tests\Feature;
use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User,ChildMenu};
use App\Models\Configurations\{Product,Variant};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\{RestaurantBillApprovalService,RestaurantPosService};
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderApprovalService;
use App\Services\Public\Business\Admin\Sales\Orders\Sales;
use App\Services\Public\Business\Admin\Finance\Payments;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
class BranchOnlineOperationsTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(string $category='retail'): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>'fin-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug',$category)->value('id'),'name'=>'Sales shop','domain'=>'fin-shop','approval_status'=>'Approved']);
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

    private function workflow(Business $b,string $moduleSlug,string $menuSlug,?string $childSlug,array $people): ApprovalWorkflow
    {
        $module=Module::where('slug',$moduleSlug)->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug',$menuSlug)->firstOrFail();
        $child=$childSlug?ChildMenu::where('menu_id',$menu->id)->where('slug',$childSlug)->firstOrFail():null;
        $w=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'child_menu_id'=>$child?->id,'scope_key'=>$child?'child:'.$child->id:'menu:'.$menu->id,'name'=>$menuSlug,'is_enabled'=>true]);
        foreach($people as $i=>$person)$w->steps()->create(['business_id'=>$b->id,'step_order'=>$i+1,'approver_user_id'=>$person->id]);return $w;
    }
    private function key(): string {return (string)Str::uuid();}
    private function queue($doc): ApprovalRequest {return ApprovalRequest::where('business_id',$doc->business_id)->where('subject_table','orders')->where('subject_id',(string)$doc->id)->firstOrFail();}
    private function approve($b,$actor,$doc,int $step):void {app(ApprovalEngine::class)->decide($b,$actor,$this->queue($doc)->id,'Approved',null,$step);}
    private function rejects(callable $fn,string $field):void {try{$fn();$this->fail('Expected validation failure.');}catch(ValidationException $e){$this->assertArrayHasKey($field,$e->errors());}}
    private function draft($b,$customer,$variant){return app(RestaurantPosService::class)->save($b,['request_key'=>$this->key(),'service_type'=>'takeaway','guest_count'=>1,'customer_id'=>$customer->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>2,'modifier_ids'=>[]]],'send_to_kitchen'=>false]);}
    private function bill($order,array $extra=[]):array {return array_replace(['version'=>$order->restaurant_version,'expected_total'=>$order->total,'request_key'=>$this->key(),'payment_mode'=>'due','payment_method'=>'cash','tendered'=>0],$extra);}
    private function cod($variant,array $extra=[]):array {return array_replace(['request_key'=>$this->key(),'payment_choice'=>'cod','customer_name'=>'Guest','customer_phone'=>'01700000000','customer_address'=>'Dhaka','items'=>[['variant_id'=>$variant->id,'quantity'=>2]]],$extra);}
    private function order($b,$customer,$variant) {return app(OnlineOrderApprovalService::class)->checkout($b,$this->cod($variant,['customer_id'=>$customer->id]));}
    private function decide($b,$person,string $table,int $id,int $step,string $decision='Approved'):void
    {
        $queue=ApprovalRequest::where('business_id',$b->id)->where('subject_table',$table)->where('subject_id',(string)$id)->firstOrFail();
        app(ApprovalEngine::class)->decide($b,$person,$queue->id,$decision,null,$step);
    }

    private function locations(Business $b,BusinessUser $maker,$variant): array
    {
        $access=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class);
        $primary=$access->ensureDefault($b);$main=app(\App\Services\Public\Business\Admin\Inventory\Movements\Inventory::class)->main($b);
        $master=app(\App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService::class);
        $branch=$master->submit($b,$maker,'branch','create',['code'=>'OUTLET','name'=>'Outlet','name_bn'=>'আউটলেট','is_active'=>true]);
        $outlet=$access->active($b)->findOrFail($branch->record_id);
        $wh=$master->submit($b,$maker,'warehouse','create',['code'=>'OUTLET-WH','name'=>'Outlet warehouse','branch_id'=>$outlet->id,'is_active'=>true]);
        $warehouse=\App\Models\Configurations\Warehouse::findOrFail($wh->record_id);
        app(\App\Services\Public\Business\Admin\Inventory\Movements\StockTransfer\StockTransferService::class)->submit($b,$maker,['request_key'=>$this->key(),'from_warehouse_id'=>$main->id,'to_warehouse_id'=>$warehouse->id,'variant_id'=>$variant->id,'quantity'=>4]);
        return [$primary,$outlet,$main,$warehouse];
    }
    private function stock(Business $b,$variant,$warehouse): float
    {return (float)DB::table('warehouse_stocks')->where('business_id',$b->id)->where('variant_id',$variant->id)->where('warehouse_id',$warehouse->id)->value('quantity');}
    private function inaccessible(callable $fn): void
    {try{$fn();$this->fail('Expected forbidden or not found.');}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){$this->assertContains($e->getStatusCode(),[403,404]);}}
    public function test_public_checkout_uses_primary_warehouse_even_when_staff_session_is_secondary():void
    {
        [$b,$maker,,,,$variant]=$this->fixture();[$primary,$outlet,$main,$warehouse]=$this->locations($b,$maker,$variant);
        request()->attributes->set('current_branch',$outlet);
        $availability=app(\App\Services\Public\Business\Admin\Configurations\Branch\PrimaryWarehouseAvailability::class);
        $this->assertEquals(6,$availability->quantity($b,$variant->fresh()));
        $s=app(OnlineOrderApprovalService::class);$data=$this->cod($variant,['branch_id'=>$outlet->id,'warehouse_id'=>$warehouse->id]);
        $o=$s->checkout($b,$data);$this->assertSame('posted',$o->posting_status);$this->assertEquals($primary->id,$o->branch_id);$this->assertEquals($main->id,$o->warehouse_id);
        $this->assertEquals(4,$this->stock($b,$variant,$main));$this->assertEquals(4,$this->stock($b,$variant,$warehouse));$this->assertEquals($o->id,$s->checkout($b,$data)->id);
        $this->assertDatabaseHas('journals',['business_id'=>$b->id,'source_type'=>'order','source_id'=>$o->id,'branch_id'=>$primary->id]);
        $this->rejects(fn()=>$s->checkout($b,array_replace($data,['items'=>[['variant_id'=>$variant->id,'quantity'=>1]]])),'request_key');
        $this->rejects(fn()=>$s->checkout($b,$this->cod($variant,['items'=>[['variant_id'=>$variant->id,'quantity'=>5]]])),'stock');
    }
    public function test_pending_online_order_is_submitted_only_in_its_branch_and_posts_at_original_warehouse():void
    {
        [$b,$maker,$one,$two,,$variant]=$this->fixture();[$primary,$outlet,$main,$warehouse]=$this->locations($b,$maker,$variant);
        $w=$this->workflow($b,'ecommerce','online-orders','online-order-list',[$one,$two]);
        $w->update(['scope_key'=>'action:'.$this->key(),'action_key'=>'ecommerce.online-order.confirm','conditions'=>json_encode(['branch_id'=>(int)$primary->id,'warehouse_id'=>(int)$main->id])]);
        $s=app(OnlineOrderApprovalService::class);$o=$s->checkout($b,$this->cod($variant));$this->assertSame('Pending',$o->approval_status);$this->assertEquals($primary->id,$o->branch_id);$this->assertEquals($main->id,$o->warehouse_id);
        $this->assertEquals(6,$this->stock($b,$variant,$main));$this->assertDatabaseCount('journals',0);
        request()->attributes->set('current_branch',$outlet);$this->inaccessible(fn()=>$s->submitExisting($b,$maker,$o->id));
        request()->attributes->set('current_branch',$primary);$s->submitExisting($b,$maker,$o->id);$this->decide($b,$one,'orders',$o->id,1);
        $this->assertEquals(6,$this->stock($b,$variant,$main));request()->attributes->set('current_branch',$outlet);$this->decide($b,$two,'orders',$o->id,2);
        $this->assertSame('posted',$o->fresh()->posting_status);$this->assertEquals(4,$this->stock($b,$variant,$main));$this->assertEquals(4,$this->stock($b,$variant,$warehouse));
    }
    public function test_manual_fulfillment_is_branch_scoped_and_approval_preserves_location():void
    {
        [$b,$maker,$one,,$customer,$variant]=$this->fixture();[$primary,$outlet,$main,$warehouse]=$this->locations($b,$maker,$variant);$o=$this->order($b,$customer,$variant);
        request()->attributes->set('current_branch',$primary);app(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::class)->markReady($b,$maker,$o->id);
        $this->workflow($b,'ecommerce','online-orders','fulfillment',[$one]);
        $s=app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryApprovalService::class);$data=['request_key'=>$this->key(),'order_id'=>$o->id,'delivery_status'=>'packed'];
        request()->attributes->set('current_branch',$outlet);$this->inaccessible(fn()=>$s->submit($b,$maker,$data));
        $this->assertEquals(0,app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderService::class)->workspace($b,$maker)->count());
        request()->attributes->set('current_branch',$primary);$doc=$s->submit($b,$maker,$data);$this->assertEquals($primary->id,$doc->branch_id);$this->assertEquals($main->id,$doc->warehouse_id);$this->assertSame('ready',$o->fresh()->delivery_status);
        request()->attributes->set('current_branch',$outlet);$this->decide($b,$one,'delivery_change_requests',$doc->id,1);$this->assertSame('packed',$o->fresh()->delivery_status);
        $this->assertDatabaseCount('journals',1);$this->assertEquals(4,$this->stock($b,$variant,$main));$this->assertEquals(4,$this->stock($b,$variant,$warehouse));
    }
    public function test_return_and_cancellation_use_original_order_location():void
    {
        [$b,$maker,$one,,$customer,$variant]=$this->fixture();[$primary,$outlet,$main,$warehouse]=$this->locations($b,$maker,$variant);
        $o=$this->order($b,$customer,$variant);$o->update(['delivery_status'=>'delivered']);
        $req=app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests\ReturnRequestService::class)->submit($b,$customer->id,$o->id,['order_item_id'=>$o->items()->firstOrFail()->id,'quantity'=>1,'reason'=>'Damaged']);
        $s=app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests\OnlineReturnApprovalService::class);
        request()->attributes->set('current_branch',$outlet);$this->inaccessible(fn()=>$s->reviewCustomerRequest($b,$maker,$req->id,['decision'=>'rejected','admin_note'=>'Reject']));
        request()->attributes->set('current_branch',$primary);$req=$s->reviewCustomerRequest($b,$maker,$req->id,['decision'=>'posted','received'=>'yes']);
        $this->assertDatabaseHas('returns',['id'=>$req->sale_return_id,'branch_id'=>$primary->id,'warehouse_id'=>$main->id,'posting_status'=>'posted']);$this->assertEquals(5,$this->stock($b,$variant,$main));
        $another=$this->order($b,$customer,$variant);app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\CancellationRequestService::class)->submit($b,$customer->id,$another->id,'Changed mind');
        $req=\App\Models\Ecommerce\CancellationRequest::where('business_id',$b->id)->where('order_id',$another->id)->firstOrFail();
        $req=app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineCancellationApprovalService::class)->reviewCustomerRequest($b,$maker,$req->id,['decision'=>'approved']);
        $this->assertDatabaseHas('sales_action_requests',['id'=>$req->sale_action_request_id,'branch_id'=>$primary->id,'warehouse_id'=>$main->id,'posting_status'=>'posted']);$this->assertEquals(5,$this->stock($b,$variant,$main));$this->assertEquals(4,$this->stock($b,$variant,$warehouse));
    }
    public function test_gateway_settlement_journal_uses_source_branch():void
    {
        [$b,$maker,$one,,$customer,$variant]=$this->fixture();[$primary,$outlet,$main,$warehouse]=$this->locations($b,$maker,$variant);$o=$this->order($b,$customer,$variant);
        DB::transaction(fn()=>app(Payments::class)->gatewayOrder($b,$o,100,'VAL-1'));
        $gp=\App\Models\Accounts\GatewayPayment::create(['business_id'=>$b->id,'order_id'=>$o->id,'tran_id'=>'TX-1','val_id'=>'VAL-1','status'=>'paid','amount'=>100]);
        $this->workflow($b,'finance','banking','bank-reconciliation',[$one]);$s=app(\App\Services\Public\Business\Admin\Finance\Banking\BankReconciliation\GatewaySettlementApprovalService::class);
        $doc=$s->submit($b,$maker,['request_key'=>$this->key(),'gateway_payment_id'=>$gp->id,'fee'=>5,'reference'=>'BANK-1']);$this->assertEquals($primary->id,$doc->branch_id);$this->assertNull($gp->fresh()->settled_at);
        request()->attributes->set('current_branch',$outlet);$this->decide($b,$one,'gateway_settlement_requests',$doc->id,1);
        $this->assertDatabaseHas('journals',['source_type'=>'gateway_settlement','source_id'=>$gp->id,'branch_id'=>$primary->id]);$this->assertNotNull($gp->fresh()->settled_at);$this->assertDatabaseCount('payments',1);
    }
    public function test_courier_cannot_dispatch_from_unconfigured_secondary_pickup():void
    {
        [$b,$maker,,,,$variant]=$this->fixture();[$primary,$outlet,$main,$warehouse]=$this->locations($b,$maker,$variant);
        $order=\App\Models\Public\Business\Admin\Sales\Orders\Order::create(['business_id'=>$b->id,'channel'=>'online','status'=>'confirmed','order_no'=>'TEST-SECONDARY','subtotal'=>100,'total'=>100,'approval_status'=>'Approved','posting_status'=>'posted','branch_id'=>$outlet->id,'warehouse_id'=>$warehouse->id]);
        $this->rejects(fn()=>app(\App\Services\Public\Business\Admin\Configurations\Branch\PrimaryWarehouseAvailability::class)->assertCourierLocation($b,$order),'courier');
        $this->assertDatabaseCount('courier_shipments',0);
    }
}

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
class DocumentOnlineActionsApprovalTest extends TestCase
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
    public function test_online_return_saves_return_before_approval_and_posts_once():void
    {
        [$b,$maker,$one,$two,$customer,$variant]=$this->fixture();$o=$this->order($b,$customer,$variant);$o->update(['delivery_status'=>'delivered']);
        $this->workflow($b,'ecommerce','online-orders','return-requests',[$one,$two]);
        $r=app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests\ReturnRequestService::class)->submit($b,$customer->id,$o->id,['order_item_id'=>$o->items()->firstOrFail()->id,'quantity'=>1,'reason'=>'Received damaged']);
        $s=app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests\OnlineReturnApprovalService::class);
        $r=$s->reviewCustomerRequest($b,$maker,$r->id,['decision'=>'posted','received'=>'yes','admin_note'=>'Physically received']);
        $this->assertSame('pending',$r->status);$this->assertNotNull($r->sale_return_id);$this->assertDatabaseHas('returns',['id'=>$r->sale_return_id,'approval_status'=>'Pending','posting_status'=>'not_posted']);$this->assertEquals(8,$variant->fresh()->stock);$this->assertEquals(0,$o->fresh()->credited);$this->assertDatabaseCount('journals',1);
        $this->decide($b,$one,'returns',$r->sale_return_id,1);$this->assertEquals(8,$variant->fresh()->stock);
        $this->decide($b,$two,'returns',$r->sale_return_id,2);$this->assertSame('posted',$r->fresh()->status);$this->assertEquals(9,$variant->fresh()->stock);$this->assertEquals(100,$o->fresh()->credited);$this->assertDatabaseCount('journals',2);
        $this->rejects(fn()=>$this->decide($b,$two,'returns',$r->sale_return_id,2),'approval');
    }
    public function test_online_cancellation_uses_sales_fallback_workflow_and_reverses_only_after_final_approval():void
    {
        [$b,$maker,$one,$two,$customer,$variant]=$this->fixture();$o=$this->order($b,$customer,$variant);$this->workflow($b,'sales','orders',null,[$one,$two]);
        app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\CancellationRequestService::class)->submit($b,$customer->id,$o->id,'Changed mind');
        $r=\App\Models\Ecommerce\CancellationRequest::where('business_id',$b->id)->firstOrFail();$s=app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineCancellationApprovalService::class);
        $r=$s->reviewCustomerRequest($b,$maker,$r->id,['decision'=>'approved']);$this->assertSame('pending',$r->status);$this->assertSame('confirmed',$o->fresh()->status);$this->assertEquals(8,$variant->fresh()->stock);
        $this->decide($b,$one,'sales_action_requests',$r->sale_action_request_id,1);$this->assertEquals(8,$variant->fresh()->stock);
        $this->decide($b,$two,'sales_action_requests',$r->sale_action_request_id,2);$this->assertSame('approved',$r->fresh()->status);$this->assertSame('cancelled',$o->fresh()->status);$this->assertEquals(10,$variant->fresh()->stock);$this->assertDatabaseCount('journals',2);
    }
    public function test_manual_fulfillment_alias_cannot_bypass_online_workflow():void
    {
        [$b,$maker,$one,$two,$customer,$variant]=$this->fixture();$o=$this->order($b,$customer,$variant);app(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::class)->markReady($b,$maker,$o->id);$this->workflow($b,'ecommerce','online-orders','fulfillment',[$one,$two]);
        $s=app(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\LogisticsDeliveryApprovalService::class);$data=['request_key'=>$this->key(),'order_id'=>$o->id,'delivery_status'=>'packed','tracking_number'=>'TEST-1'];$doc=$s->submit($b,$maker,$data);$this->assertSame('Pending',$doc->approval_status);$this->assertSame('ready',$o->fresh()->delivery_status);$this->assertSame($doc->id,$s->submit($b,$maker,$data)->id);
        $this->decide($b,$one,'delivery_change_requests',$doc->id,1);$this->assertSame('ready',$o->fresh()->delivery_status);$this->decide($b,$two,'delivery_change_requests',$doc->id,2);$this->assertSame('packed',$o->fresh()->delivery_status);$this->assertSame('TEST-1',$o->fresh()->tracking_number);$this->assertDatabaseCount('journals',1);
    }
    public function test_gateway_settlement_uses_existing_payment_and_defers_clearing_journal():void
    {
        [$b,$maker,$one,$two,$customer,$variant]=$this->fixture();$o=$this->order($b,$customer,$variant);
        DB::transaction(fn()=>app(Payments::class)->gatewayOrder($b,$o,100,'VAL-1'));
        $gp=\App\Models\Accounts\GatewayPayment::create(['business_id'=>$b->id,'order_id'=>$o->id,'tran_id'=>'TX-1','val_id'=>'VAL-1','status'=>'paid','amount'=>100]);
        $this->workflow($b,'finance','banking','bank-reconciliation',[$one,$two]);
        $s=app(\App\Services\Public\Business\Admin\Finance\Banking\BankReconciliation\GatewaySettlementApprovalService::class);$doc=$s->submit($b,$maker,['request_key'=>$this->key(),'gateway_payment_id'=>$gp->id,'fee'=>5,'reference'=>'BANK-1']);
        $this->assertNull($gp->fresh()->settled_at);$this->assertDatabaseCount('journals',2);$this->assertDatabaseCount('payments',1);
        $this->decide($b,$one,'gateway_settlement_requests',$doc->id,1);$this->assertNull($gp->fresh()->settled_at);$this->decide($b,$two,'gateway_settlement_requests',$doc->id,2);$this->assertNotNull($gp->fresh()->settled_at);$this->assertEquals(5,$gp->fresh()->fee);$this->assertDatabaseCount('journals',3);$this->assertDatabaseCount('payments',1);
        $this->assertDatabaseHas('journals',['source_type'=>'gateway_settlement','source_id'=>$gp->id]);
    }
    public function test_conflicting_fulfillment_policies_fail_closed():void
    {
        [$b,$maker,$one,$two,$customer,$variant]=$this->fixture();$o=$this->order($b,$customer,$variant);app(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::class)->markReady($b,$maker,$o->id);$this->workflow($b,'ecommerce','online-orders','fulfillment',[$one]);$this->workflow($b,'logistics','delivery','delivery-list',[$two]);
        $s=app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryApprovalService::class);
        $this->rejects(fn()=>$s->submit($b,$maker,['request_key'=>$this->key(),'order_id'=>$o->id,'delivery_status'=>'packed']),'approval');$this->assertDatabaseCount('delivery_change_requests',0);$this->assertSame('ready',$o->fresh()->delivery_status);
    }
    public function test_rejected_delivery_does_not_change_order_and_can_submit_new_instruction():void
    {
        [$b,$maker,$one,,$customer,$variant]=$this->fixture();$o=$this->order($b,$customer,$variant);app(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::class)->markReady($b,$maker,$o->id);$this->workflow($b,'ecommerce','online-orders','fulfillment',[$one]);$s=app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryApprovalService::class);
        $doc=$s->submit($b,$maker,['request_key'=>$this->key(),'order_id'=>$o->id,'delivery_status'=>'packed']);$this->decide($b,$one,'delivery_change_requests',$doc->id,1,'Rejected');$this->assertSame('Rejected',$doc->fresh()->approval_status);$this->assertSame('ready',$o->fresh()->delivery_status);
        $next=$s->submit($b,$maker,['request_key'=>$this->key(),'order_id'=>$o->id,'delivery_status'=>'packed']);$this->assertNotEquals($doc->id,$next->id);
    }
}

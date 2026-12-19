<?php

namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessCustomer,BusinessRole,BusinessUser,BusinessUserAccess,ChildMenu,Menu,Module,User};
use App\Models\Configurations\{Product,ShippingMethod,Variant};
use App\Models\Ecommerce\ReturnRequest;
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\{OnlineOrderApprovalService,OnlineOrderService};
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests\{OnlineReturnApprovalService,ReturnRequestService};
use App\Services\Public\Business\Admin\Finance\Receivables\Collections\CustomerCollectionService;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Sales\Returns\{SalesReturnApprovalService,SaleRefundApprovalService};
use App\Services\Public\Business\Public\Ecommerce\Account\Orders\OrderProgress;
use App\Services\Public\Business\Public\Ecommerce\Account\Notifications\CustomerOrderNotifications;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EcommerceFulfillmentReturnTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>'flow-owner@example.test','approval_status'=>'Approved']);
        $business=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','retail')->value('id'),
            'name'=>'Flow shop','domain'=>'flow-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        $role=BusinessRole::create(['business_id'=>$business->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $actor=BusinessUser::create(['business_id'=>$business->id,'user_id'=>$owner->id,'role_id'=>$role->id,'name'=>'Owner','email'=>$owner->email,'password'=>'test-secret','approval_status'=>'Approved']);
        $buyer=User::create(['name'=>'Buyer','email'=>'flow-buyer@example.test','approval_status'=>'Approved']);
        $customer=BusinessCustomer::create(['business_id'=>$business->id,'user_id'=>$buyer->id,'name'=>'Buyer','email'=>$buyer->email,'password'=>'test-secret','approval_status'=>'Approved']);
        $product=Product::create(['business_id'=>$business->id,'name'=>'Rice','sku'=>'FLOW-RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);
        $variant=Variant::create(['business_id'=>$business->id,'product_id'=>$product->id,'sku'=>'FLOW-RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        DB::transaction(fn()=>app(Inventory::class)->move($business,$variant,10,'opening',70,'opening',$variant->id));
        $shipping=ShippingMethod::create(['business_id'=>$business->id,'name'=>'Local delivery','charge'=>30,'is_active'=>true,'approval_status'=>'Approved']);
        $data=['request_key'=>(string)Str::uuid(),'payment_choice'=>'cod','customer_id'=>$customer->id,'customer_name'=>'Buyer','customer_phone'=>'01700000000',
            'customer_address'=>'Dhaka','shipping_method_id'=>$shipping->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>2]]];
        $order=app(OnlineOrderApprovalService::class)->checkout($business,$data);
        return [$business,$actor,$customer,$variant,$order,$data];
    }

    private function invalid(callable $callback,string $field): void
    {
        try{$callback();$this->fail('Expected validation failure for '.$field);}
        catch(ValidationException $exception){$this->assertArrayHasKey($field,$exception->errors());}
    }

    private function receive(Order $order,float $quantity=1,bool $restock=true,array $extra=[]): array
    {
        return array_replace(['request_key'=>(string)Str::uuid(),'order_id'=>$order->id,'received'=>true,
            'items'=>[['order_item_id'=>$order->items()->firstOrFail()->id,'quantity'=>$quantity,'restock'=>$restock]]],$extra);
    }

    private function reviewer(Business $business): BusinessUser
    {
        $user=User::create(['name'=>'Reviewer','email'=>'flow-review@example.test','approval_status'=>'Approved']);
        $role=BusinessRole::create(['business_id'=>$business->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $reviewer=BusinessUser::create(['business_id'=>$business->id,'user_id'=>$user->id,'role_id'=>$role->id,'name'=>'Reviewer','email'=>$user->email,'password'=>'test-secret','approval_status'=>'Approved']);
        $module=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','pending-approvals')->firstOrFail();
        BusinessUserAccess::create(['business_user_id'=>$reviewer->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
        return $reviewer;
    }

    public function test_online_checkout_source_location_and_idempotency_are_preserved(): void
    {
        [$business,,$customer,$variant,$order,$data]=$this->fixture();
        $this->assertSame('online',$order->channel);$this->assertSame('standard',$order->order_type);$this->assertSame('delivery',$order->service_type);
        $this->assertSame('pending',$order->delivery_status);$this->assertNotNull($order->branch_id);$this->assertNotNull($order->warehouse_id);
        $this->assertSame($order->id,app(OnlineOrderApprovalService::class)->checkout($business,$data)->id);
        $this->assertEquals(8,$variant->fresh()->stock);$this->assertDatabaseCount('orders',1);
        $this->invalid(fn()=>app(OnlineOrderApprovalService::class)->checkout($business,array_replace($data,['customer_address'=>'Different address'])),'request_key');
        $other=BusinessCustomer::create(['business_id'=>$business->id,'user_id'=>$customer->user_id,'name'=>'Another customer','email'=>'other-flow@example.test','approval_status'=>'Approved']);
        $this->assertFalse(app(OnlineOrderService::class)->customer($business,$other->id)->whereKey($order->id)->exists());
        $order->update(['deleted_at'=>now()]);
        $this->assertFalse(app(OnlineOrderService::class)->customer($business,$customer->id)->whereKey($order->id)->exists());
    }

    public function test_customer_return_reserves_quantity_and_cannot_control_stock_disposition(): void
    {
        [$business,$actor,$customer,$variant,$order]=$this->fixture();$order->update(['delivery_status'=>'delivered']);
        $service=app(ReturnRequestService::class);$item=$order->items()->firstOrFail();
        $request=$service->submit($business,$customer->id,$order->id,['order_item_id'=>$item->id,'quantity'=>1,'reason'=>'Wrong item','restock'=>false]);
        $this->assertTrue($request->fresh()->restock);$this->assertEquals(1,$service->available($order)[$item->id]);
        $this->invalid(fn()=>$service->submit($business,$customer->id,$order->id,['order_item_id'=>$item->id,'quantity'=>2,'reason'=>'Duplicate']),'quantity');
        $this->invalid(fn()=>app(SalesReturnApprovalService::class)->submit($business,$actor,$this->receive($order,2)),'items');
        $this->assertDatabaseCount('returns',0);$this->assertDatabaseCount('ecommerce_return_requests',1);$this->assertEquals(8,$variant->fresh()->stock);$this->assertEquals(0,$order->fresh()->credited);
    }

    public function test_delivery_return_requires_physical_receipt_and_rejects_in_transit_goods(): void
    {
        [$business,$actor,$customer,,$order]=$this->fixture();$service=app(SalesReturnApprovalService::class);
        $order->update(['delivery_status'=>'shipped','dispatched_at'=>now()]);
        $this->invalid(fn()=>$service->submit($business,$actor,$this->receive($order)),'order_id');
        $order->update(['delivery_status'=>'returned','delivery_returned_at'=>now()]);
        $this->invalid(fn()=>$service->submit($business,$actor,$this->receive($order,1,true,['received'=>false])),'received');
        $this->invalid(fn()=>app(ReturnRequestService::class)->submit($business,$customer->id,$order->id,['order_item_id'=>$order->items()->first()->id,'quantity'=>1,'reason'=>'Undelivered']),'order');
        $return=$service->submit($business,$actor,$this->receive($order));
        $this->assertSame('posted',$return->posting_status);$this->assertEquals(100,$order->fresh()->credited);
    }

    public function test_damaged_return_credits_without_stock_and_refund_excludes_delivery_charge(): void
    {
        [$business,$actor,,$variant,$order]=$this->fixture();$order->update(['delivery_status'=>'delivered']);
        app(CustomerCollectionService::class)->submit($business,$actor,['request_key'=>(string)Str::uuid(),'document_id'=>$order->id,'amount'=>230,'method'=>'cash']);
        $service=app(SalesReturnApprovalService::class);$damaged=$service->submit($business,$actor,$this->receive($order,1,false));
        $this->assertSame('posted',$damaged->posting_status);$this->assertEquals(8,$variant->fresh()->stock);$this->assertEquals(100,$order->fresh()->credited);
        $this->assertDatabaseMissing('stock_movements',['business_id'=>$business->id,'source_type'=>'return','source_id'=>$damaged->id]);
        $this->assertDatabaseHas('return_items',['return_id'=>$damaged->id,'restock'=>false]);
        $journal=DB::table('journals')->where('business_id',$business->id)->where('source_type','return')->where('source_id',$damaged->id)->first();
        $this->assertEquals(100,DB::table('journal_lines')->where('journal_id',$journal->id)->sum('debit'));
        $sellable=$service->submit($business,$actor,$this->receive($order,1,true));
        $this->assertEquals(9,$variant->fresh()->stock);$this->assertEquals(200,$order->fresh()->credited);$this->assertSame('returned',$order->fresh()->status);
        $refunds=app(SaleRefundApprovalService::class);
        foreach([$damaged,$sellable] as $return)$refunds->submit($business,$actor,['request_key'=>(string)Str::uuid(),'return_id'=>$return->id,'amount'=>100,'method'=>'cash']);
        $this->assertEquals(100,$damaged->fresh()->refunded);$this->assertEquals(100,$sellable->fresh()->refunded);
        $this->invalid(fn()=>$refunds->submit($business,$actor,['request_key'=>(string)Str::uuid(),'return_id'=>$sellable->id,'amount'=>.01,'method'=>'cash']),'amount');
        $this->assertEquals(200,DB::table('payments')->where('business_id',$business->id)->where('reference_type','return')->sum('amount'));
        DB::table('customer_notification_scan')->where('id',1)->update(['activated_at'=>now()->subMinute()]);
        $notices=app(CustomerOrderNotifications::class);$notices->scan();$notices->scan();
        $this->assertSame(2,DB::table('customer_order_notifications')->where('order_id',$order->id)->where('event_type','refund.paid')->count());
        $this->assertSame(2,DB::table('customer_order_notifications')->where('order_id',$order->id)->where('event_type','credit.processed')->count());
    }

    public function test_returned_parcel_honours_online_return_approval_before_stock_or_credit(): void
    {
        [$business,$actor,,$variant,$order]=$this->fixture();$reviewer=$this->reviewer($business);
        $module=Module::where('slug','ecommerce')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','online-orders')->firstOrFail();$child=ChildMenu::where('menu_id',$menu->id)->where('slug','return-requests')->firstOrFail();
        $workflow=ApprovalWorkflow::create(['business_id'=>$business->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'child_menu_id'=>$child->id,'scope_key'=>'child:'.$child->id,'name'=>'Online return review','is_enabled'=>true]);
        $workflow->steps()->create(['business_id'=>$business->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
        $order->update(['delivery_status'=>'returned','dispatched_at'=>now(),'delivery_returned_at'=>now()]);
        $return=app(SalesReturnApprovalService::class)->submit($business,$actor,$this->receive($order,2));
        $this->assertSame('Pending',$return->approval_status);$this->assertEquals(8,$variant->fresh()->stock);$this->assertEquals(0,$order->fresh()->credited);
        $request=ApprovalRequest::where('business_id',$business->id)->where('subject_table','returns')->where('subject_id',(string)$return->id)->firstOrFail();
        $review=$this->actingAs($reviewer->fresh(),'business_admin')->get('http://admin.flow-shop.saas.test/approval/pending-approvals')
            ->assertOk()->assertSee('Stock disposition')->assertSee('Return to sellable stock')->assertSee('Goods physically received');
        if($directory=getenv('WORKFLOW_PREVIEW_DIR')){
            if(!is_dir($directory))mkdir($directory,0755,true);
            file_put_contents($directory.'/approval-return.html',$review->getContent());
        }
        app(ApprovalEngine::class)->decide($business,$reviewer,$request->id,'Approved',null,1);
        $this->assertSame('posted',$return->fresh()->posting_status);$this->assertEquals(10,$variant->fresh()->stock);$this->assertEquals(200,$order->fresh()->credited);
    }

    public function test_returned_parcel_cannot_bypass_online_return_permission(): void
    {
        [$business,$owner,,$variant,$order]=$this->fixture();$staff=$this->reviewer($business);
        $sales=Module::where('slug','sales')->firstOrFail();$menu=Menu::where('module_id',$sales->id)->where('slug','returns')->firstOrFail();
        BusinessUserAccess::create(['business_user_id'=>$staff->id,'module_id'=>$sales->id,'menu_id'=>$menu->id,'can_view'=>true,'can_create'=>true,'approval_status'=>'Approved']);
        $order->update(['delivery_status'=>'returned','dispatched_at'=>now()]);
        try{app(SalesReturnApprovalService::class)->submit($business,$staff,$this->receive($order,2));$this->fail('Missing online permission was bypassed.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception){$this->assertContains($exception->getStatusCode(),[403,404]);}
        $this->assertDatabaseCount('returns',0);$this->assertEquals(8,$variant->fresh()->stock);$this->assertEquals(0,$order->fresh()->credited);
    }

    public function test_customer_progress_does_not_show_unapproved_or_failed_delivery_as_delivered(): void
    {
        [,,$customer,,$order]=$this->fixture();
        $pending=new Order(['approval_status'=>'Pending','posting_status'=>'not_posted','status'=>'draft','delivery_status'=>'pending']);
        $this->assertSame('received',OrderProgress::state($pending));$this->assertCount(1,array_filter(OrderProgress::timeline($pending),fn($step)=>$step['done']));
        $order->delivery_status='failed';$this->assertSame('failed',OrderProgress::state($order));
        $this->assertFalse(collect(OrderProgress::timeline($order))->firstWhere('key','delivered')['done']);
        $order->delivery_status='returned';$this->assertFalse(collect(OrderProgress::timeline($order))->firstWhere('key','delivered')['done']);
        $order->status='returned';$this->assertSame('return_processed',OrderProgress::state($order));
    }

    public function test_customer_order_detail_returns_and_receipt_render_with_owned_records(): void
    {
        [$business,,$customer,,$order]=$this->fixture();$order->update(['delivery_status'=>'delivered','delivered_at'=>now()]);
        app(ReturnRequestService::class)->submit($business,$customer->id,$order->id,[
            'order_item_id'=>$order->items()->firstOrFail()->id,'quantity'=>1,'reason'=>'Customer changed their mind',
        ]);
        $detail=$this->actingAs($customer->fresh(),'business_customer')
            ->get('http://flow-shop.saas.test/account/orders/'.$order->id)->assertOk()->assertSee('Delivery tracking')->assertSee($order->order_no);
        $returns=$this->get('http://flow-shop.saas.test/account/returns')->assertOk()->assertSee('Customer changed their mind');
        $receipt=$this->get('http://flow-shop.saas.test/account/orders/'.$order->id.'/receipt')->assertOk()->assertSee($order->order_no);
        if($directory=getenv('WORKFLOW_PREVIEW_DIR')){
            if(!is_dir($directory))mkdir($directory,0755,true);
            foreach(['customer-order'=>$detail,'customer-returns'=>$returns,'customer-receipt'=>$receipt] as $name=>$response){
                file_put_contents($directory.'/'.$name.'.html',$response->getContent());
            }
        }
        $order->update(['deleted_at'=>now()]);
        $this->get('http://flow-shop.saas.test/account/orders/'.$order->id)->assertNotFound();
    }

    public function test_delivery_notices_require_posted_order_and_are_deduplicated(): void
    {
        [$business,,,,$order]=$this->fixture();
        DB::table('customer_notification_scan')->where('id',1)->update(['activated_at'=>now()->subMinute()]);
        $order->update(['approval_status'=>'Pending','posting_status'=>'not_posted','delivery_status'=>'ready']);
        $service=app(CustomerOrderNotifications::class);$service->scan();
        $this->assertDatabaseMissing('customer_order_notifications',['order_id'=>$order->id,'event_type'=>'ready']);
        foreach(['ready','failed','returned'] as $state){
            $order->update(['approval_status'=>'Approved','posting_status'=>'posted','delivery_status'=>$state]);
            $service->scan();$service->scan();
            $this->assertSame(1,DB::table('customer_order_notifications')->where('business_id',$business->id)->where('order_id',$order->id)->where('event_type',$state)->count());
        }
    }
}

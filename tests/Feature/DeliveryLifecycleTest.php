<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessCustomer;
use App\Models\BusinessRole;
use App\Models\BusinessUser;
use App\Models\BusinessUserAccess;
use App\Models\ChildMenu;
use App\Models\Configurations\Product;
use App\Models\Configurations\Variant;
use App\Models\Ecommerce\CancellationRequest;
use App\Models\Menu;
use App\Models\Module;
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Models\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryChangeRequest;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Retail\CourierShipment;
use App\Models\User;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderApprovalService;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Logistics\Cod\CodCollection\CodCollectionService;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\LogisticsDeliveryApprovalService;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DeliveryLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner = User::create(['name'=>'Owner','email'=>'delivery-owner@test.local','approval_status'=>'Approved']);
        $business = Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','retail')->value('id'),
            'name'=>'Delivery shop','domain'=>'delivery-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        $role = BusinessRole::create(['business_id'=>$business->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $actor = BusinessUser::create(['business_id'=>$business->id,'user_id'=>$owner->id,'role_id'=>$role->id,'name'=>'Owner',
            'email'=>$owner->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $staff = BusinessRole::create(['business_id'=>$business->id,'name'=>'Approver','is_owner'=>false,'approval_status'=>'Approved']);
        $approval = Module::where('slug','approval')->firstOrFail();
        $menu = Menu::where('module_id',$approval->id)->where('slug','pending-approvals')->firstOrFail();
        $reviewers = [];
        foreach ([1,2] as $number) {
            $identity = User::create(['name'=>'Reviewer '.$number,'email'=>'delivery-review-'.$number.'@test.local','approval_status'=>'Approved']);
            $reviewer = BusinessUser::create(['business_id'=>$business->id,'user_id'=>$identity->id,'role_id'=>$staff->id,
                'name'=>$identity->name,'email'=>$identity->email,'password'=>'secret-secret','approval_status'=>'Approved']);
            BusinessUserAccess::create(['business_user_id'=>$reviewer->id,'module_id'=>$approval->id,'menu_id'=>$menu->id,
                'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
            $reviewers[] = $reviewer;
        }
        $customer = BusinessCustomer::create(['business_id'=>$business->id,'user_id'=>$owner->id,'name'=>'Buyer',
            'email'=>'delivery-buyer@test.local','approval_status'=>'Approved']);
        $product = Product::create(['business_id'=>$business->id,'name'=>'Parcel','sku'=>'PARCEL','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true]);
        $variant = Variant::create(['business_id'=>$business->id,'product_id'=>$product->id,'sku'=>'PARCEL-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true]);
        DB::transaction(fn () => app(Inventory::class)->move($business,$variant,20,'opening',70,'opening',$variant->id));
        return [$business,$actor,$reviewers[0],$reviewers[1],$customer,$variant];
    }

    private function order(Business $business, BusinessCustomer $customer, Variant $variant): Order
    {
        return app(OnlineOrderApprovalService::class)->checkout($business,[
            'request_key'=>(string)Str::uuid(),'payment_choice'=>'cod','customer_id'=>$customer->id,
            'customer_name'=>'Buyer','customer_phone'=>'01700000000','customer_address'=>'Road 1, Dhaka',
            'items'=>[['variant_id'=>$variant->id,'quantity'=>2]],
        ]);
    }

    private function adminOrder(Business $business, BusinessUser $actor, BusinessCustomer $customer, Variant $variant): Order
    {
        return app(\App\Services\Public\Business\Admin\Sales\Orders\SalesOrderApprovalService::class)->submit($business,$actor,[
            'request_key'=>(string)Str::uuid(),'service_type'=>'delivery','customer_id'=>$customer->id,
            'customer_name'=>'Buyer','customer_phone'=>'01700000000','customer_address'=>'Road 1, Dhaka',
            'items'=>[['variant_id'=>$variant->id,'quantity'=>2]],'pay_amount'=>0,'shipping'=>0,
        ]);
    }

    private function transition(Business $business, BusinessUser $actor, Order $order, string $state, array $extra=[])
    {
        $order->refresh();
        return app(LogisticsDeliveryApprovalService::class)->submit($business,$actor,array_replace([
            'request_key'=>(string)Str::uuid(),'order_id'=>$order->id,'expected_version'=>$order->delivery_version,
            'delivery_status'=>$state,
        ],$extra));
    }

    private function dispatch(Business $business, BusinessUser $actor, Order $order): void
    {
        app(DeliveryWorkflow::class)->markReady($business,$actor,$order->id);
        $this->transition($business,$actor,$order,'packed');
        $this->transition($business,$actor,$order,'shipped',['delivery_method'=>'own_rider','rider_name'=>'Rider','rider_phone'=>'01800000000']);
    }

    private function rejects(callable $callback, string $field): void
    {
        try { $callback(); $this->fail('Expected validation failure.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey($field,$error->errors()); }
    }

    private function workflow(Business $business, string $moduleSlug, string $menuSlug, string $childSlug, array $reviewers): void
    {
        $module=Module::where('slug',$moduleSlug)->firstOrFail();
        $menu=Menu::where('module_id',$module->id)->where('slug',$menuSlug)->firstOrFail();
        $child=ChildMenu::where('menu_id',$menu->id)->where('slug',$childSlug)->firstOrFail();
        $workflow=ApprovalWorkflow::create(['business_id'=>$business->id,'module_id'=>$module->id,'menu_id'=>$menu->id,
            'child_menu_id'=>$child->id,'scope_key'=>'child:'.$child->id,'name'=>'Delivery review','is_enabled'=>true]);
        foreach($reviewers as $i=>$reviewer)$workflow->steps()->create(['business_id'=>$business->id,'step_order'=>$i+1,'approver_user_id'=>$reviewer->id]);
    }

    private function approve(Business $business, BusinessUser $reviewer, string $table, int $id, int $step): void
    {
        $queue=ApprovalRequest::where('business_id',$business->id)->where('subject_table',$table)->where('subject_id',(string)$id)->firstOrFail();
        app(ApprovalEngine::class)->decide($business,$reviewer,$queue->id,'Approved',null,$step);
    }

    public function test_explicit_sales_handoff_is_required_for_online_and_admin_delivery(): void
    {
        [$business,$actor,,,$customer,$variant]=$this->fixture();
        $online=$this->order($business,$customer,$variant);
        $admin=$this->adminOrder($business,$actor,$customer,$variant);
        $workflow=app(DeliveryWorkflow::class);
        $this->assertSame(0,$workflow->query($business,$actor)->count());
        $this->rejects(fn ()=>$this->transition($business,$actor,$online,'packed'),'delivery_status');
        $first=$workflow->markReady($business,$actor,$online->id);
        $second=$workflow->markReady($business,$actor,$online->id);
        $this->assertSame($first->delivery_version,$second->delivery_version);
        $workflow->markReady($business,$actor,$admin->id);
        $this->assertSame(2,$workflow->query($business,$actor)->count());
        $this->assertSame('online',$online->fresh()->channel);$this->assertSame('admin',$admin->fresh()->channel);
        $this->assertDatabaseCount('delivery_change_requests',0);
        $this->assertEquals(16,$variant->fresh()->stock);
    }

    public function test_delivery_and_cod_are_separate_idempotent_operations(): void
    {
        [$business,$actor,,,$customer,$variant]=$this->fixture();$order=$this->order($business,$customer,$variant);
        $this->dispatch($business,$actor,$order);
        $this->assertSame('shipped',$order->refresh()->delivery_status);$this->assertEquals(1,$order->delivery_attempts);
        $this->assertNotNull($order->dispatched_at);$this->assertEquals(0,$order->paid);
        $this->transition($business,$actor,$order,'delivered',['reason'=>'Received by Buyer']);
        $this->assertNotNull($order->refresh()->delivered_at);$this->assertEquals(0,$order->paid);
        $this->assertDatabaseCount('journals',1);$this->assertDatabaseCount('payments',0);$this->assertEquals(18,$variant->fresh()->stock);
        $input=['request_key'=>(string)Str::uuid(),'document_id'=>$order->id,'amount'=>100,'method'=>'cash','reference_no'=>'RIDER-RECEIPT-1'];
        $service=app(CodCollectionService::class);$receipt=$service->submit($business,$actor,$input);
        $again=$service->submit($business,$actor,$input);
        $this->assertSame($receipt->id,$again->id);$this->assertSame('posted',$receipt->posting_status);
        $this->assertEquals(100,$order->refresh()->paid);$this->assertEquals(100,DeliveryWorkflow::due($order));
        $this->assertDatabaseCount('payments',1);$this->assertDatabaseCount('journals',2);
        $this->rejects(fn ()=>$service->submit($business,$actor,array_replace($input,['request_key'=>(string)Str::uuid(),'amount'=>101])),'amount');
        $this->assertEquals(100,$order->refresh()->paid);$this->assertDatabaseCount('payments',1);
    }

    public function test_dispatch_cannot_skip_packing_or_missing_assignment(): void
    {
        [$business,$actor,,,$customer,$variant]=$this->fixture();$order=$this->order($business,$customer,$variant);
        app(DeliveryWorkflow::class)->markReady($business,$actor,$order->id);
        $this->rejects(fn ()=>$this->transition($business,$actor,$order,'delivered',['reason'=>'Shortcut']),'delivery_status');
        $this->transition($business,$actor,$order,'packed');
        $this->rejects(fn ()=>$this->transition($business,$actor,$order,'shipped'),'courier_name');
        $this->assertSame('packed',$order->refresh()->delivery_status);$this->assertEquals(0,$order->delivery_attempts);
        $this->transition($business,$actor,$order,'shipped',['delivery_method'=>'courier','courier_name'=>'Manual courier','tracking_number'=>'TRACK-1']);
        $this->rejects(fn ()=>$this->transition($business,$actor,$order,'delivered'),'reason');
        $this->rejects(fn ()=>$this->transition($business,$actor,$order,'delivered',['reason'=>'Received','customer_address'=>'Changed after dispatch']),'customer_address');
        $this->assertSame('shipped',$order->refresh()->delivery_status);
    }

    public function test_failed_delivery_can_retry_and_return_without_automatic_stock_or_credit(): void
    {
        [$business,$actor,,,$customer,$variant]=$this->fixture();$order=$this->order($business,$customer,$variant);
        $this->dispatch($business,$actor,$order);
        $this->transition($business,$actor,$order,'failed',['reason'=>'Recipient unavailable']);
        $this->transition($business,$actor,$order,'ready',['reason'=>'Retry tomorrow']);
        $this->transition($business,$actor,$order,'packed');
        $this->transition($business,$actor,$order,'shipped');
        $this->assertEquals(2,$order->refresh()->delivery_attempts);
        $this->transition($business,$actor,$order,'failed',['reason'=>'Recipient refused']);
        $this->transition($business,$actor,$order,'returned',['reason'=>'Parcel physically received at store']);
        $this->assertNotNull($order->refresh()->delivery_returned_at);$this->assertEquals(0,$order->credited);
        $this->assertEquals(18,$variant->fresh()->stock);$this->assertDatabaseCount('returns',0);$this->assertDatabaseCount('journals',1);
        $order->update(['credited'=>100]);
        $this->rejects(fn ()=>$this->transition($business,$actor,$order,'ready'),'delivery_status');
    }

    public function test_kitchen_and_pending_cancellation_block_ready_handoff(): void
    {
        [$business,$actor,,,$customer,$variant]=$this->fixture();$order=$this->order($business,$customer,$variant);
        $line=$order->items()->firstOrFail();$line->update(['kitchen_status'=>'queued']);
        $workflow=app(DeliveryWorkflow::class);
        $this->rejects(fn ()=>$workflow->markReady($business,$actor,$order->id),'delivery_status');
        $line->update(['kitchen_status'=>'ready']);
        $cancel=CancellationRequest::create(['business_id'=>$business->id,'customer_id'=>$customer->id,'order_id'=>$order->id,'reason'=>'Changed mind','status'=>'pending']);
        $this->rejects(fn ()=>$workflow->markReady($business,$actor,$order->id),'delivery_status');
        $cancel->update(['status'=>'rejected']);
        $this->assertSame('ready',$workflow->markReady($business,$actor,$order->id)->delivery_status);
    }

    public function test_delivery_changes_wait_for_final_approval_and_keep_idempotency(): void
    {
        [$business,$actor,$one,$two,$customer,$variant]=$this->fixture();$order=$this->order($business,$customer,$variant);
        app(DeliveryWorkflow::class)->markReady($business,$actor,$order->id);$order->refresh();
        $this->workflow($business,'logistics','delivery','delivery-list',[$one,$two]);
        $input=['request_key'=>(string)Str::uuid(),'order_id'=>$order->id,'delivery_status'=>'packed','expected_version'=>$order->delivery_version,'courier_name'=>'Local courier'];
        $service=app(LogisticsDeliveryApprovalService::class);$document=$service->submit($business,$actor,$input);
        $this->assertSame('Pending',$document->approval_status);$this->assertSame('ready',$order->refresh()->delivery_status);
        $this->assertSame($document->id,$service->submit($business,$actor,$input)->id);
        $this->rejects(fn ()=>$this->transition($business,$actor,$order,'packed'),'delivery_status');
        $review=$this->actingAs($one->fresh(),'business_admin')->get('http://admin.delivery-shop.saas.test/approval/pending-approvals')
            ->assertOk()->assertSee('Requested delivery details')->assertSee('Local courier')->assertSee('Road 1, Dhaka');
        if($directory=getenv('WORKFLOW_PREVIEW_DIR')){
            if(!is_dir($directory))mkdir($directory,0755,true);
            file_put_contents($directory.'/approval-delivery.html',$review->getContent());
        }
        $this->approve($business,$one,'delivery_change_requests',$document->id,1);
        $this->assertSame('ready',$order->refresh()->delivery_status);$this->assertNull($order->courier_name);
        $this->approve($business,$two,'delivery_change_requests',$document->id,2);
        $this->assertSame('packed',$order->refresh()->delivery_status);$this->assertSame('Local courier',$order->courier_name);
        $this->assertDatabaseCount('journals',1);$this->assertEquals(18,$variant->fresh()->stock);
    }

    public function test_cod_finance_approval_does_not_settle_the_order_early(): void
    {
        [$business,$actor,$one,$two,$customer,$variant]=$this->fixture();$order=$this->order($business,$customer,$variant);
        $this->dispatch($business,$actor,$order);$this->transition($business,$actor,$order,'delivered',['reason'=>'Received by Buyer']);
        $this->workflow($business,'finance','receivables','collections',[$one,$two]);
        $input=['request_key'=>(string)Str::uuid(),'document_id'=>$order->id,'amount'=>200,'method'=>'bank','reference_no'=>'BANK-SETTLEMENT-1'];
        $service=app(CodCollectionService::class);$document=$service->submit($business,$actor,$input);
        $this->assertEquals(0,$order->refresh()->paid);$this->assertDatabaseCount('payments',0);
        $this->rejects(fn ()=>$service->submit($business,$actor,array_replace($input,['request_key'=>(string)Str::uuid()])),'amount');
        $this->approve($business,$one,'finance_payment_requests',$document->id,1);$this->assertEquals(0,$order->refresh()->paid);
        $this->approve($business,$two,'finance_payment_requests',$document->id,2);$this->assertEquals(200,$order->refresh()->paid);
        $this->assertEquals(0,DeliveryWorkflow::due($order));$this->assertDatabaseCount('payments',1);
    }

    public function test_stale_delivery_versions_and_uncertain_courier_reservations_fail_closed(): void
    {
        [$business,$actor,,,$customer,$variant]=$this->fixture();$order=$this->order($business,$customer,$variant);
        app(DeliveryWorkflow::class)->markReady($business,$actor,$order->id);$order->refresh();$old=$order->delivery_version;
        $this->transition($business,$actor,$order,'ready',['courier_name'=>'Assigned courier']);
        $this->rejects(fn ()=>$this->transition($business,$actor,$order,'packed',['expected_version'=>$old]),'expected_version');
        $shipment=CourierShipment::create(['business_id'=>$business->id,'order_id'=>$order->id,'provider'=>'pathao','status'=>'unknown','request_id'=>$order->order_no]);
        $this->rejects(fn ()=>$this->transition($business,$actor,$order,'packed'),'delivery_status');
        $this->assertSame('ready',$order->refresh()->delivery_status);$this->assertNull($shipment->consignment_id);
    }

    public function test_foreign_tenant_orders_are_invisible_and_cannot_be_queued(): void
    {
        [$business,$actor,,,$customer,$variant]=$this->fixture();$order=$this->order($business,$customer,$variant);
        $other=Business::create(['owner_id'=>$business->owner_id,'category_id'=>$business->category_id,'name'=>'Other shop','domain'=>'delivery-other','approval_status'=>'Approved']);
        $foreign=Order::create(['business_id'=>$other->id,'order_no'=>'FOREIGN','channel'=>'admin','order_type'=>'standard','status'=>'confirmed','service_type'=>'delivery','subtotal'=>10,'total'=>10,'approval_status'=>'Approved','posting_status'=>'posted']);
        $this->assertFalse(app(DeliveryWorkflow::class)->query($business,$actor)->whereKey($foreign->id)->exists());
        try {app(DeliveryWorkflow::class)->markReady($business,$actor,$foreign->id);$this->fail('Foreign order accepted.');}
        catch(HttpException $error){$this->assertSame(404,$error->getStatusCode());}
        $this->assertSame('pending',$foreign->fresh()->delivery_status);
    }
    public function test_ecommerce_fulfillment_alias_cannot_modify_admin_delivery_orders(): void
    {
        [$business,$actor,,,$customer,$variant]=$this->fixture();$order=$this->adminOrder($business,$actor,$customer,$variant);
        app(DeliveryWorkflow::class)->markReady($business,$actor,$order->id);
        try {
            app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryApprovalService::class)->submit($business,$actor,[
                'request_key'=>(string)Str::uuid(),'order_id'=>$order->id,'delivery_status'=>'packed',
            ]);
            $this->fail('Ecommerce permission accepted an admin order.');
        } catch(HttpException $error) { $this->assertSame(404,$error->getStatusCode()); }
        $this->assertSame('ready',$order->refresh()->delivery_status);$this->assertDatabaseCount('delivery_change_requests',0);
    }

    public function test_http_delivery_edits_require_the_displayed_version_for_both_routes(): void
    {
        [$business,$actor,,,$customer,$variant]=$this->fixture();
        $this->actingAs($actor,'business_admin');
        $order=$this->order($business,$customer,$variant);
        app(DeliveryWorkflow::class)->markReady($business,$actor,$order->id);
        $version=$order->refresh()->delivery_version;
        $base='http://admin.delivery-shop.saas.test';

        foreach (['/logistics/delivery/delivery-list/','/ecommerce/online-orders/fulfillment/'] as $path) {
            $this->putJson($base.$path.$order->id,[
                'request_key'=>(string)Str::uuid(),'delivery_status'=>'ready',
                'courier_name'=>'Unversioned courier','customer_address'=>'Unversioned address',
            ])->assertUnprocessable()->assertJsonValidationErrors('expected_version');
            $this->assertSame('ready',$order->refresh()->delivery_status);
            $this->assertSame($version,$order->delivery_version);
            $this->assertSame('Road 1, Dhaka',$order->customer_address);
            $this->assertNull($order->courier_name);
            $this->assertDatabaseCount('delivery_change_requests',0);
        }
    }

}

<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessRole;
use App\Models\BusinessUser;
use App\Models\Configurations\Product;
use App\Models\Configurations\Variant;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\User;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use App\Services\Public\Business\Admin\Restaurant\KitchenDisplay\KitchenTickets\KitchenTicketService;
use App\Services\Public\Business\Admin\Sales\Orders\CancelSale;
use App\Services\Public\Business\Admin\Sales\Orders\OrderKitchenService;
use App\Services\Public\Business\Admin\Sales\Orders\OrderWorkspace;
use App\Services\Public\Business\Admin\Sales\Orders\SalesOrderApprovalService;
use App\Services\Public\Business\Admin\Sales\Pos\RetailSaleApprovalService;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantPosService;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SalesKitchenFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $category = 'restaurant'): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner = User::create(['name'=>'Owner','email'=>'kitchen-owner@test.local','approval_status'=>'Approved']);
        $business = Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug',$category)->value('id'),
            'name'=>'Kitchen fulfillment','domain'=>'kitchen-flow','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        $role = BusinessRole::create(['business_id'=>$business->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $actor = BusinessUser::create(['business_id'=>$business->id,'user_id'=>$owner->id,'role_id'=>$role->id,
            'name'=>'Owner','email'=>$owner->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $product = Product::create(['business_id'=>$business->id,'name'=>'Packed meal','sku'=>'MEAL',
            'price'=>100,'cost'=>60,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);
        $variant = Variant::create(['business_id'=>$business->id,'product_id'=>$product->id,'sku'=>'MEAL-1',
            'price'=>100,'cost'=>60,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        DB::transaction(fn () => app(Inventory::class)->move($business,$variant,10,'opening',60,'opening',$variant->id));
        $this->actingAs($actor,'business_admin');
        return [$business,$actor,$variant];
    }

    private function order(Business $business, BusinessUser $actor, Variant $variant, array $extra = []): Order
    {
        return app(SalesOrderApprovalService::class)->submit($business,$actor,array_replace([
            'request_key'=>(string)Str::uuid(),'service_type'=>'delivery','customer_name'=>'Buyer',
            'customer_phone'=>'01700000000','customer_address'=>'House 1, Dhaka',
            'items'=>[['variant_id'=>$variant->id,'quantity'=>2]],'pay_amount'=>0,
        ],$extra));
    }

    private function validation(callable $callback, string $field): void
    {
        try { $callback();$this->fail('Expected validation for '.$field); }
        catch (ValidationException $exception) { $this->assertArrayHasKey($field,$exception->errors()); }
    }

    public function test_admin_delivery_passes_through_kitchen_without_posting_stock_or_money_twice(): void
    {
        [$business,$actor,$variant]=$this->fixture();
        $order=$this->order($business,$actor,$variant);
        $this->assertSame('admin',$order->channel);
        $this->assertSame('standard',$order->order_type);
        $this->assertSame('delivery',$order->service_type);
        $this->assertSame('posted',$order->posting_status);
        $this->assertEquals(8,$variant->fresh()->stock);
        $journals=DB::table('journals')->count();$movements=DB::table('stock_movements')->count();
        $send=app(OrderKitchenService::class);$kitchen=app(KitchenTicketService::class);
        $order=$send->send($business,$actor,$order->id,(int)$order->restaurant_version);
        $this->assertSame('queued',$order->items()->first()->kitchen_status);
        $this->assertSame(1,(int)$order->items()->first()->kitchen_batch);
        $this->assertCount(1,$kitchen->orders($business,null,$actor));
        $order=$send->send($business,$actor,$order->id,(int)$order->restaurant_version);
        $this->assertSame(1,(int)$order->items()->first()->kitchen_batch);
        $this->validation(fn()=>app(DeliveryWorkflow::class)->markReady($business,$actor,$order->id),'delivery_status');
        $this->validation(fn()=>app(CancelSale::class)->validate($business,$order),'order');
        $item=$order->items()->first();
        $this->validation(fn()=>$kitchen->update($business,$order->id,$item->id,(int)$order->restaurant_version,'ready',$actor),'status');
        $order=$kitchen->update($business,$order->id,$item->id,(int)$order->restaurant_version,'preparing',$actor);
        $order=$kitchen->update($business,$order->id,$item->id,(int)$order->restaurant_version,'ready',$actor);
        $ready=app(DeliveryWorkflow::class)->markReady($business,$actor,$order->id);
        $this->assertSame('ready',$ready->delivery_status);
        $this->assertNotNull($ready->delivery_ready_at);
        $this->assertCount(0,$kitchen->orders($business,null,$actor));
        $this->assertTrue(app(DeliveryWorkflow::class)->query($business,$actor)->whereKey($order->id)->exists());
        $this->validation(fn()=>$send->send($business,$actor,$order->id,(int)$ready->restaurant_version),'kitchen');
        $this->assertEquals(8,$variant->fresh()->stock);
        $this->assertSame($journals,DB::table('journals')->count());
        $this->assertSame($movements,DB::table('stock_movements')->count());
        $this->assertDatabaseCount('payments',0);
    }

    public function test_unapproved_order_cannot_be_sent_and_delivery_contact_is_required(): void
    {
        [$business,$actor,$variant]=$this->fixture();
        $this->validation(fn()=>$this->order($business,$actor,$variant,['customer_address'=>'']),'customer_address');
        $this->assertDatabaseCount('orders',0);
        $order=$this->order($business,$actor,$variant);
        DB::table('orders')->where('id',$order->id)->update(['status'=>'draft','approval_status'=>'Pending','posting_status'=>'not_posted']);
        $this->validation(fn()=>app(OrderKitchenService::class)->send($business,$actor,$order->id,1),'kitchen');
        $this->assertNull($order->items()->first()->kitchen_status);
        $this->assertCount(0,app(KitchenTicketService::class)->orders($business,null,$actor));
    }

    public function test_restaurant_draft_and_legacy_paid_bill_keep_the_same_kitchen_ticket(): void
    {
        [$business,$actor,$variant]=$this->fixture();
        $pos=app(RestaurantPosService::class);$kitchen=app(KitchenTicketService::class);
        $draft=$pos->save($business,[
            'request_key'=>(string)Str::uuid(),'service_type'=>'takeaway','guest_count'=>1,
            'items'=>[['variant_id'=>$variant->id,'quantity'=>2,'modifier_ids'=>[]]],
        ]);
        $this->assertNull($draft->branch_id);
        $this->assertNull($draft->posted_at);
        $queued=app(OrderKitchenService::class)->send($business,$actor,$draft->id,(int)$draft->restaurant_version);
        $item=$queued->items()->first();
        $this->assertSame('queued',$item->kitchen_status);
        $this->assertCount(1,$kitchen->orders($business,null,$actor));
        $this->assertEquals(10,$variant->fresh()->stock);
        $this->assertDatabaseCount('journals',0);

        $paid=$pos->checkout($business,$draft->id,[
            'request_key'=>(string)Str::uuid(),'version'=>$queued->restaurant_version,'expected_total'=>200,
            'payment_mode'=>'full','tendered'=>200,'payment_method'=>'cash',
        ]);
        $this->assertSame($draft->id,$paid->id);
        $this->assertSame('confirmed',$paid->status);
        $this->assertNotNull($paid->posted_at);
        $this->assertNull($paid->posting_status);
        $this->assertNull($paid->approval_input);
        $this->assertCount(1,$tickets=$kitchen->orders($business,null,$actor));
        $this->assertTrue($tickets[0]['kitchen_tracking']);
        $this->assertSame($item->id,$tickets[0]['items'][0]['id']);
        $prepared=$kitchen->update($business,$paid->id,$item->id,(int)$paid->restaurant_version,'preparing',$actor);
        $ready=$kitchen->update($business,$paid->id,$item->id,(int)$prepared->restaurant_version,'ready',$actor);
        $pos->serve($business,$paid->id,(int)$ready->restaurant_version);
        $this->assertCount(0,$kitchen->orders($business,null,$actor));
        $this->assertEquals(8,$variant->fresh()->stock);
        $this->assertSame(1,DB::table('journals')->where('source_type','order')->count());
        $this->assertSame(1,DB::table('journals')->where('source_type','payment')->count());
        $this->assertDatabaseCount('payments',1);
    }

    public function test_pending_restaurant_bill_cannot_use_legacy_kitchen_compatibility(): void
    {
        [$business,$actor,$variant]=$this->fixture();
        $draft=app(RestaurantPosService::class)->save($business,[
            'request_key'=>(string)Str::uuid(),'service_type'=>'takeaway','guest_count'=>1,
            'items'=>[['variant_id'=>$variant->id,'quantity'=>1,'modifier_ids'=>[]]],'send_to_kitchen'=>true,
        ]);
        $draft->update(['approval_input'=>'{}','posting_status'=>'not_posted','approval_status'=>'Pending']);
        $item=$draft->items()->first();
        $this->validation(fn()=>app(OrderKitchenService::class)->send($business,$actor,$draft->id,(int)$draft->restaurant_version),'kitchen');
        $this->validation(fn()=>app(KitchenTicketService::class)->update($business,$draft->id,$item->id,(int)$draft->restaurant_version,'preparing',$actor),'kitchen');
        $this->assertCount(0,app(KitchenTicketService::class)->orders($business,null,$actor));
        $this->assertSame('queued',$item->fresh()->kitchen_status);
        $this->assertEquals(10,$variant->fresh()->stock);
        $this->assertDatabaseCount('journals',0);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_kot_rechecks_version_branch_and_effective_permission(): void
    {
        [$business,$actor,$variant]=$this->fixture();$order=$this->order($business,$actor,$variant);
        $sent=app(OrderKitchenService::class)->send($business,$actor,$order->id,1);
        try {app(OrderKitchenService::class)->send($business,$actor,$order->id,1);$this->fail('Stale version accepted.');}
        catch(HttpException $exception){$this->assertSame(409,$exception->getStatusCode());}
        $role=BusinessRole::create(['business_id'=>$business->id,'name'=>'Read only','is_owner'=>false,'approval_status'=>'Approved']);
        $identity=User::create(['name'=>'Staff','email'=>'kitchen-staff@test.local','approval_status'=>'Approved']);
        $staff=BusinessUser::create(['business_id'=>$business->id,'user_id'=>$identity->id,'role_id'=>$role->id,
            'name'=>'Staff','email'=>$identity->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        try {app(OrderKitchenService::class)->send($business,$staff,$order->id,(int)$sent->restaurant_version);$this->fail('Unauthorized staff accepted.');}
        catch(HttpException $exception){$this->assertSame(403,$exception->getStatusCode());}
        $request=app(MasterDataApprovalService::class)->submit($business,$actor,'branch','create',['code'=>'KITCHEN-2','name'=>'Second branch','is_active'=>true]);
        $branch=app(BranchAccess::class)->active($business)->findOrFail($request->record_id);
        request()->attributes->set('current_branch',$branch);
        try {app(OrderKitchenService::class)->send($business,$actor,$order->id,(int)$sent->restaurant_version);$this->fail('Cross-branch order accepted.');}
        catch(ModelNotFoundException){$this->assertTrue(true);}
        $this->assertCount(0,app(KitchenTicketService::class)->orders($business,null,$actor));
    }

    public function test_online_list_cannot_be_widened_by_an_admin_source_filter(): void
    {
        [$business,$actor,$variant]=$this->fixture();$admin=$this->order($business,$actor,$variant);
        $online=$admin->replicate();$online->channel='online';$online->order_no='ONLINE-ONLY';
        $online->request_key=(string)Str::uuid();$online->code=null;$online->save();
        $request=Request::create('/sales/online-orders','GET',['source'=>'admin']);
        $ids=app(OrderWorkspace::class)->query($business,$actor,$request,'online')->pluck('id')->all();
        $this->assertSame([$online->id],$ids);
        $this->validation(fn()=>app(OrderWorkspace::class)->query($business,$actor,Request::create('/','GET',['source'=>'pos'])),'source');
    }

    public function test_retail_pos_source_is_admin_and_operation_type_is_preserved(): void
    {
        [$business,$actor,$variant]=$this->fixture('retail');
        $order=app(RetailSaleApprovalService::class)->submit($business,$actor,[
            'request_key'=>(string)Str::uuid(),'items'=>[['variant_id'=>$variant->id,'quantity'=>1]],
            'expected_total'=>100,'payment_mode'=>'full','tendered'=>100,'payment_method'=>'cash',
        ]);
        $this->assertSame('admin',$order->channel);
        $this->assertSame('retail_pos',$order->order_type);
        $this->assertSame('counter',$order->service_type);
        $this->assertEquals(100,$order->paid);
    }

    public function test_kot_is_rejected_when_the_business_has_no_kitchen_entitlement(): void
    {
        [$business,$actor,$variant]=$this->fixture('retail');
        $order=$this->order($business,$actor,$variant);
        $this->validation(fn()=>app(OrderKitchenService::class)->send($business,$actor,$order->id,1),'kitchen');
        $this->assertNull($order->items()->first()->kitchen_status);
    }

    public function test_delivery_recipient_can_differ_from_registered_customer_with_missing_contact(): void
    {
        [$business,$actor,$variant]=$this->fixture();
        $customer=\App\Models\BusinessCustomer::create(['business_id'=>$business->id,'user_id'=>$actor->user_id,
            'name'=>'Account holder','email'=>'account-holder@test.local','phone'=>null,'approval_status'=>'Approved']);
        $order=$this->order($business,$actor,$variant,['customer_id'=>$customer->id,'customer_name'=>'Parcel recipient',
            'customer_phone'=>'01900000000','customer_address'=>'Recipient address']);
        $this->assertSame('posted',$order->posting_status);
        $this->assertSame('Parcel recipient',$order->customer_name);
        $this->assertSame('01900000000',$order->customer_phone);
        $this->assertSame('Recipient address',$order->customer_address);
        $this->assertEquals($customer->id,$order->customer_id);
        $this->assertNull($customer->fresh()->phone);
    }

    public function test_pending_legacy_pos_snapshot_still_posts_after_channel_migration(): void
    {
        [$business,$actor,$variant]=$this->fixture('retail');
        $identity=User::create(['name'=>'Approver','email'=>'legacy-pos-approver@test.local','approval_status'=>'Approved']);
        $role=BusinessRole::create(['business_id'=>$business->id,'name'=>'Approver','is_owner'=>false,'approval_status'=>'Approved']);
        $reviewer=BusinessUser::create(['business_id'=>$business->id,'user_id'=>$identity->id,'role_id'=>$role->id,
            'name'=>'Approver','email'=>$identity->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $approvalModule=\App\Models\Module::where('slug','approval')->firstOrFail();
        $approvalMenu=\App\Models\Menu::where('module_id',$approvalModule->id)->where('slug','pending-approvals')->firstOrFail();
        \App\Models\BusinessUserAccess::create(['business_user_id'=>$reviewer->id,'module_id'=>$approvalModule->id,
            'menu_id'=>$approvalMenu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
        $salesModule=\App\Models\Module::where('slug','sales')->firstOrFail();
        $posMenu=\App\Models\Menu::where('module_id',$salesModule->id)->where('slug','retail-pos')->firstOrFail();
        $workflow=\App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow::create([
            'business_id'=>$business->id,'module_id'=>$salesModule->id,'menu_id'=>$posMenu->id,
            'scope_key'=>'menu:'.$posMenu->id,'name'=>'POS review','is_enabled'=>true]);
        $workflow->steps()->create(['business_id'=>$business->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
        $customer=\App\Models\BusinessCustomer::create(['business_id'=>$business->id,'user_id'=>$actor->user_id,
            'name'=>'Credit buyer','email'=>'legacy-pos-buyer@test.local','approval_status'=>'Approved']);
        $order=app(RetailSaleApprovalService::class)->submit($business,$actor,[
            'request_key'=>(string)Str::uuid(),'customer_id'=>$customer->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>2]],
            'expected_total'=>200,'payment_mode'=>'due','tendered'=>0,'payment_method'=>'cash',
        ]);
        $this->assertSame('Pending',$order->approval_status);
        $queue=\App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest::where('business_id',$business->id)
            ->where('subject_table','orders')->where('subject_id',(string)$order->id)->firstOrFail();
        // Reconstruct the pre-upgrade immutable snapshot while the row already has its migrated source/type.
        $input=json_decode($order->approval_input,true,512,JSON_THROW_ON_ERROR);
        unset($input['data']['_order_workflow_version'],$input['data']['service_type']);
        $order->update(['approval_input'=>json_encode($input,JSON_THROW_ON_ERROR)]);
        $frozen=json_decode($queue->document_snapshot,true,512,JSON_THROW_ON_ERROR);
        unset($frozen['order_type'],$frozen['service_type']);
        $frozen['channel']='pos';$frozen['input']=$input;
        $queue->update(['document_snapshot'=>json_encode($frozen,JSON_THROW_ON_ERROR)]);
        app(\App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine::class)->decide($business,$reviewer,$queue->id,'Approved',null,1);
        $this->assertSame('posted',$order->fresh()->posting_status);
        $this->assertSame('admin',$order->fresh()->channel);
        $this->assertSame('retail_pos',$order->fresh()->order_type);
        $this->assertEquals(8,$variant->fresh()->stock);
        $this->assertDatabaseCount('journals',1);
    }
}

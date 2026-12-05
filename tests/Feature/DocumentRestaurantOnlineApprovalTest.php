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
class DocumentRestaurantOnlineApprovalTest extends TestCase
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
    public function test_restaurant_bill_uses_same_document_and_posts_only_after_final_step():void
    {
        [$b,$maker,$one,$two,$customer,$variant]=$this->fixture('restaurant');$this->workflow($b,'sales','restaurant-pos',null,[$one,$two]);
        $o=$this->draft($b,$customer,$variant);$service=app(RestaurantBillApprovalService::class);$data=$this->bill($o);
        $this->rejects(fn()=>app(RestaurantPosService::class)->send($b,$o->id,$o->restaurant_version),'approval');
        $this->rejects(fn()=>$service->submitBill($b,$maker,$o->id,array_replace($data,['payment_mode'=>'full','tendered'=>200])),'payment_mode');
        $pending=$service->submitBill($b,$maker,$o->id,$data);$this->assertSame($o->id,$pending->id);$this->assertSame('Pending',$pending->approval_status);$this->assertSame('draft',$pending->status);$this->assertDatabaseCount('orders',1);$this->assertEquals(10,$variant->fresh()->stock);$this->assertDatabaseCount('journals',0);$this->assertDatabaseCount('payments',0);
        $this->assertSame($pending->id,$service->submitBill($b,$maker,$o->id,$data)->id);$this->approve($b,$one,$o,1);$this->assertEquals(10,$variant->fresh()->stock);
        $this->approve($b,$two,$o,2);$this->assertSame('posted',$o->fresh()->posting_status);$this->assertSame('confirmed',$o->fresh()->status);$this->assertEquals(8,$variant->fresh()->stock);$this->assertDatabaseCount('journals',1);$this->assertDatabaseCount('payments',0);
        $this->rejects(fn()=>$this->approve($b,$two,$o,2),'approval');
    }
    public function test_restaurant_rejection_keeps_stock_and_allows_safe_draft_cancellation():void
    {
        [$b,$maker,$one,,$customer,$variant]=$this->fixture('restaurant');$this->workflow($b,'sales','restaurant-pos',null,[$one]);$o=$this->draft($b,$customer,$variant);$o=app(RestaurantBillApprovalService::class)->submitBill($b,$maker,$o->id,$this->bill($o));
        app(ApprovalEngine::class)->decide($b,$one,$this->queue($o)->id,'Rejected','No',1);$this->assertSame('Rejected',$o->fresh()->approval_status);$this->assertEquals(10,$variant->fresh()->stock);$this->assertDatabaseCount('journals',0);
        $cancel=app(RestaurantPosService::class)->cancel($b,$o->id,$o->fresh()->restaurant_version,'Rejected');$this->assertSame('cancelled',$cancel->status);$this->assertDatabaseCount('orders',1);
    }
    public function test_cod_guest_order_saves_then_staff_submits_and_two_approvers_post():void
    {
        [$b,$maker,$one,$two,,$variant]=$this->fixture();$this->workflow($b,'ecommerce','online-orders','online-order-list',[$one,$two]);$service=app(OnlineOrderApprovalService::class);$data=$this->cod($variant);$o=$service->checkout($b,$data);
        $this->assertSame('draft',$o->status);$this->assertSame('Pending',$o->approval_status);$this->assertDatabaseCount('approval_requests',0);$this->assertDatabaseCount('order_items',1);$this->assertEquals(10,$variant->fresh()->stock);$this->assertSame($o->id,$service->checkout($b,$data)->id);
        $this->rejects(fn()=>app(Sales::class)->create($b,$this->cod($variant),'online'),'approval');$this->rejects(fn()=>app(Payments::class)->payOrder($b,$o,1,'cash'),'order');
        $service->submitExisting($b,$maker,$o->id);$service->submitExisting($b,$maker,$o->id);$this->assertDatabaseCount('approval_requests',1);$this->approve($b,$one,$o,1);$this->assertDatabaseCount('journals',0);$this->approve($b,$two,$o,2);$this->assertSame('posted',$o->fresh()->posting_status);$this->assertEquals(8,$variant->fresh()->stock);$this->assertDatabaseCount('orders',1);$this->assertDatabaseCount('payments',0);$this->assertDatabaseCount('journals',1);
    }
    public function test_online_prepayment_is_blocked_and_price_change_stops_approval():void
    {
        [$b,$maker,$one,,,$variant]=$this->fixture();$this->workflow($b,'ecommerce','online-orders','online-order-list',[$one]);$s=app(OnlineOrderApprovalService::class);$this->rejects(fn()=>$s->checkout($b,$this->cod($variant,['payment_choice'=>'sslcommerz'])),'payment_choice');$this->assertDatabaseCount('orders',0);
        $o=$s->checkout($b,$this->cod($variant));$s->submitExisting($b,$maker,$o->id);$variant->update(['price'=>110]);$this->rejects(fn()=>$this->approve($b,$one,$o,1),'approval');$this->assertEquals(10,$variant->fresh()->stock);$this->assertDatabaseCount('journals',0);$this->assertSame('Pending',$o->fresh()->approval_status);
    }
    public function test_no_workflow_public_checkout_keeps_immediate_posting():void
    {
        [$b,,,,,$variant]=$this->fixture();$o=app(OnlineOrderApprovalService::class)->checkout($b,$this->cod($variant));$this->assertSame('confirmed',$o->status);$this->assertEquals(8,$variant->fresh()->stock);$this->assertDatabaseCount('journals',1);$this->assertDatabaseCount('approval_requests',0);
    }
}

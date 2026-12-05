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
use App\Services\Public\Business\Admin\Finance\Payments;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\{RestaurantPosService,RestaurantBillApprovalService};
use App\Services\Public\Business\Admin\Restaurant\KitchenDisplay\KitchenTickets\KitchenTicketService;
use App\Models\Configurations\RecipeItem;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class BranchRestaurantPosTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>'restaurant-branch-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>'Restaurant shop','domain'=>'restaurant-branch-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $ownerRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $staffRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $maker=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$owner->id,'role_id'=>$ownerRole->id,'name'=>'Owner','email'=>$owner->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $approval=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$approval->id)->where('slug','pending-approvals')->firstOrFail();
        $approvers=[];
        foreach([1,2] as $n){
            $u=User::create(['name'=>'Reviewer '.$n,'email'=>'restaurant-branch-review-'.$n.'@test.local','approval_status'=>'Approved']);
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
    private function check($b,$maker,$customer,$variant,$warehouse): Order
    {return app(RestaurantPosService::class)->save($b,$this->data($customer,$variant,$warehouse,['service_type'=>'takeaway','guest_count'=>1]),null,$maker);}
    private function bill(Order $order,array $extra=[]): array
    {return array_replace(['request_key'=>(string)Str::uuid(),'version'=>$order->restaurant_version,'expected_total'=>(float)$order->total,'payment_mode'=>'full','payment_method'=>'cash','tendered'=>(float)$order->total],$extra);}
    public function test_outlet_cash_bill_posts_once_and_keeps_other_warehouse_unchanged(): void
    {
        [$b,$maker,,,$customer,$variant,,$outlet,$main,$warehouse]=$this->fixture();
        $this->actingAs($maker,'business_admin');request()->attributes->set('current_branch',$outlet);
        $order=$this->check($b,$maker,$customer,$variant,$warehouse);
        $this->assertEquals($outlet->id,$order->branch_id);$this->assertEquals($warehouse->id,$order->warehouse_id);
        $this->assertEquals(4,$this->stock($b,$variant,$warehouse));
        $input=$this->bill($order,['tendered'=>250]);$service=app(RestaurantBillApprovalService::class);
        $posted=$service->submitBill($b,$maker,$order->id,$input);
        $this->assertSame('posted',$posted->posting_status);$this->assertEquals(200,$posted->paid);$this->assertEquals(50,$posted->restaurant_change);
        $this->assertEquals(2,$this->stock($b,$variant,$warehouse));$this->assertEquals(6,$this->stock($b,$variant,$main));
        $this->assertDatabaseHas('payments',['reference_type'=>'order','reference_id'=>$posted->id,'branch_id'=>$outlet->id,'amount'=>200]);
        $this->assertDatabaseHas('journals',['source_type'=>'order','source_id'=>$posted->id,'branch_id'=>$outlet->id]);
        $this->assertEquals($posted->id,$service->submitBill($b,$maker,$order->id,$input)->id);
        $this->assertEquals(1,DB::table('payments')->where('reference_type','order')->where('reference_id',$order->id)->count());
        $this->assertEquals(2,$this->stock($b,$variant,$warehouse));
    }
    public function test_approval_uses_saved_branch_and_warehouse_not_reviewer_workspace(): void
    {
        [$b,$maker,$first,,$customer,$variant,$primary,$outlet,$main,$warehouse]=$this->fixture();
        $this->actingAs($maker,'business_admin');request()->attributes->set('current_branch',$outlet);
        $condition=app(ApprovalPolicyResolver::class)->normalize($b,Actions::RESTAURANT_BILL,['branch_id'=>$outlet->id,'warehouse_id'=>$warehouse->id,'min_total'=>'100']);
        $this->workflow($b,'restaurant-pos',[$first],Actions::RESTAURANT_BILL,$condition);
        $order=$this->check($b,$maker,$customer,$variant,$warehouse);$service=app(RestaurantBillApprovalService::class);
        $this->failValidation(fn()=>$service->submitBill($b,$maker,$order->id,$this->bill($order)),'payment_mode');
        $order=$service->submitBill($b,$maker,$order->id,$this->bill($order,['payment_mode'=>'due','tendered'=>0]));
        $this->assertSame('Pending',$order->approval_status);$this->assertEquals(4,$this->stock($b,$variant,$warehouse));
        $this->assertEquals(0,DB::table('journals')->where('source_type','order')->where('source_id',$order->id)->count());
        request()->attributes->set('current_branch',$primary);
        app(ApprovalEngine::class)->decide($b,$first,$this->approval($order)->id,'Approved',null,1);
        $this->assertSame('posted',$order->fresh()->posting_status);$this->assertEquals(2,$this->stock($b,$variant,$warehouse));$this->assertEquals(6,$this->stock($b,$variant,$main));
        $this->assertEquals(0,$order->fresh()->paid);
    }
    public function test_other_branch_warehouse_and_check_are_not_accessible(): void
    {
        [$b,$maker,,,$customer,$variant,$primary,$outlet,$main,$warehouse]=$this->fixture();
        $this->actingAs($maker,'business_admin');request()->attributes->set('current_branch',$outlet);
        $this->failValidation(fn()=>$this->check($b,$maker,$customer,$variant,$main),'warehouse_id');
        $order=$this->check($b,$maker,$customer,$variant,$warehouse);
        request()->attributes->set('current_branch',$primary);
        $this->expectException(ModelNotFoundException::class);
        app(RestaurantPosService::class)->find($b,$order->id);
    }
    public function test_kitchen_queue_is_branch_scoped(): void
    {
        [$b,$maker,,,$customer,$variant,$primary,$outlet,,$warehouse]=$this->fixture();
        $this->actingAs($maker,'business_admin');request()->attributes->set('current_branch',$outlet);
        $order=$this->check($b,$maker,$customer,$variant,$warehouse);
        $order=app(RestaurantPosService::class)->send($b,$order->id,$order->restaurant_version);
        $kitchen=app(KitchenTicketService::class);$this->assertEquals([$order->id],array_column($kitchen->orders($b),'id'));
        request()->attributes->set('current_branch',$primary);$this->assertSame([],$kitchen->orders($b));
        $this->expectException(ModelNotFoundException::class);
        $kitchen->update($b,$order->id,$order->items()->firstOrFail()->id,$order->restaurant_version,'preparing');
    }
    public function test_recipe_consumes_only_original_warehouse(): void
    {
        [$b,$maker,,,$customer,$ingredient,,$outlet,$main,$warehouse]=$this->fixture();
        $ingredient->product->update(['is_ingredient'=>true]);
        $food=Product::create(['business_id'=>$b->id,'name'=>'Meal','sku'=>'MEAL','price'=>100,'cost'=>0,'track_stock'=>false,'is_active'=>true]);
        $variant=Variant::create(['business_id'=>$b->id,'product_id'=>$food->id,'sku'=>'MEAL-1','price'=>100,'cost'=>0,'stock'=>0,'is_active'=>true]);
        RecipeItem::create(['business_id'=>$b->id,'food_variant_id'=>$variant->id,'ingredient_variant_id'=>$ingredient->id,'quantity'=>1,'approval_status'=>'Approved']);
        $this->actingAs($maker,'business_admin');request()->attributes->set('current_branch',$outlet);
        $order=$this->check($b,$maker,$customer,$variant,$warehouse);
        app(RestaurantBillApprovalService::class)->submitBill($b,$maker,$order->id,$this->bill($order));
        $this->assertEquals(2,$this->stock($b,$ingredient,$warehouse));$this->assertEquals(6,$this->stock($b,$ingredient,$main));
    }
    public function test_later_payment_posts_in_original_branch(): void
    {
        [$b,$maker,,,$customer,$variant,,$outlet,,$warehouse]=$this->fixture();
        $this->actingAs($maker,'business_admin');request()->attributes->set('current_branch',$outlet);
        $order=$this->check($b,$maker,$customer,$variant,$warehouse);
        $order=app(RestaurantBillApprovalService::class)->submitBill($b,$maker,$order->id,$this->bill($order,['payment_mode'=>'due','tendered'=>0]));
        $input=$this->bill($order,['payment_mode'=>'partial','tendered'=>50]);
        app(RestaurantPosService::class)->pay($b,$order->id,$input);
        $this->assertEquals(50,$order->fresh()->paid);
        $this->assertDatabaseHas('payments',['reference_type'=>'order','reference_id'=>$order->id,'branch_id'=>$outlet->id,'amount'=>50]);
    }
}

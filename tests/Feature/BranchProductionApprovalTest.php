<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User};
use App\Models\Configurations\{Product,Variant,Warehouse,RecipeItem};
use App\Services\Public\Business\Admin\Restaurant\Production\ProductionService;
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions,ApprovalPolicyResolver};
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,BranchMembershipService};
use App\Services\Public\Business\Admin\Inventory\Movements\{Inventory,StockTransfer\StockTransferService};
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BranchProductionApprovalTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>'fin-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>'Restaurant production','domain'=>'branch-production','approval_status'=>'Approved']);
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
        $product=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_ingredient'=>true,'is_active'=>true]);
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

    private function setupBatch(): array
    {
        [$b,$maker,$reviewer,$unassigned,,$ingredient,$primary,$outlet,$main,$warehouse]=$this->fixture();
        $p=Product::create(['business_id'=>$b->id,'name'=>'Prepared rice','sku'=>'PREP','price'=>200,'cost'=>0,'track_stock'=>true,'is_ingredient'=>false,'is_active'=>true]);
        $food=Variant::create(['business_id'=>$b->id,'product_id'=>$p->id,'sku'=>'PREP-1','price'=>200,'cost'=>0,'stock'=>0,'is_active'=>true]);
        $recipe=RecipeItem::create(['business_id'=>$b->id,'food_variant_id'=>$food->id,'ingredient_variant_id'=>$ingredient->id,'quantity'=>1,'is_active'=>true,'approval_status'=>'Approved']);
        request()->attributes->set('current_branch',$outlet);
        return [$b,$maker,$reviewer,$unassigned,$ingredient,$food,$primary,$outlet,$main,$warehouse,$recipe];
    }
    private function workflow($b,array $reviewers): void
    {
        $module=Module::where('slug','restaurant')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','production')->firstOrFail();
        $w=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'scope_key'=>'menu:'.$menu->id,'name'=>'Production review','is_enabled'=>true]);
        foreach($reviewers as $i=>$person)$w->steps()->create(['business_id'=>$b->id,'step_order'=>$i+1,'approver_user_id'=>$person->id]);
    }
    private function data($food,$warehouse): array
    {return ['request_key'=>(string)Str::uuid(),'food_variant_id'=>$food->id,'warehouse_id'=>$warehouse->id,'quantity'=>2];}
    private function stock($b,$variant,$warehouse): float
    {return (float)DB::table('warehouse_stocks')->where('business_id',$b->id)->where('variant_id',$variant->id)->where('warehouse_id',$warehouse->id)->value('quantity');}
    private function requestFor($doc): ApprovalRequest
    {return ApprovalRequest::where('business_id',$doc->business_id)->where('subject_table','restaurant_productions')->where('subject_id',(string)$doc->id)->firstOrFail();}
    private function invalid(callable $fn,string $field): void
    {try{$fn();$this->fail('Expected validation error: '.$field);}catch(ValidationException $e){$this->assertArrayHasKey($field,$e->errors());}}
    public function test_pending_batch_posts_only_after_approval_in_original_warehouse(): void
    {
        [$b,$maker,$reviewer,,$ingredient,$food,$primary,,$main,$warehouse]=$this->setupBatch();$this->workflow($b,[$reviewer]);
        $service=app(ProductionService::class);$data=$this->data($food,$warehouse);$doc=$service->post($b,$data,$maker);
        $this->assertSame('Pending',$doc->approval_status);$this->assertSame('not_posted',$doc->posting_status);$this->assertNull($doc->posted_at);
        $this->assertSame($doc->id,$service->post($b,$data,$maker)->id);$this->assertEquals(4,$this->stock($b,$ingredient,$warehouse));$this->assertEquals(0,$this->stock($b,$food,$warehouse));
        $this->assertDatabaseMissing('stock_movements',['source_type'=>'restaurant_production','source_id'=>$doc->id]);
        request()->attributes->set('current_branch',$primary);
        app(ApprovalEngine::class)->decide($b,$reviewer,$this->requestFor($doc)->id,'Approved',null,1);
        $this->assertSame('posted',$doc->fresh()->posting_status);$this->assertEquals(2,$this->stock($b,$ingredient,$warehouse));$this->assertEquals(2,$this->stock($b,$food,$warehouse));$this->assertEquals(6,$this->stock($b,$ingredient,$main));
        $this->assertEquals(2,DB::table('stock_movements')->where('source_type','restaurant_production')->where('source_id',$doc->id)->count());
        $this->assertDatabaseMissing('journals',['source_type'=>'restaurant_production','source_id'=>$doc->id]);
    }
    public function test_wrong_branch_and_unapproved_posting_are_blocked(): void
    {
        [$b,$maker,$reviewer,,$ingredient,$food,,,$main,$warehouse]=$this->setupBatch();$this->workflow($b,[$reviewer]);$service=app(ProductionService::class);
        $this->invalid(fn()=>$service->post($b,$this->data($food,$main),$maker),'warehouse_id');
        $doc=$service->post($b,$this->data($food,$warehouse),$maker);
        $this->invalid(fn()=>DB::transaction(fn()=>app(Inventory::class)->move($b,$ingredient,-1,'ingredient-consumption',70,'restaurant_production',$doc->id,'',(int)$warehouse->id)),'approval');
        $this->assertEquals(4,$this->stock($b,$ingredient,$warehouse));
    }
    public function test_recipe_change_blocks_final_posting(): void
    {
        [$b,$maker,$reviewer,,$ingredient,$food,,,$main,$warehouse,$recipe]=$this->setupBatch();$this->workflow($b,[$reviewer]);
        $doc=app(ProductionService::class)->post($b,$this->data($food,$warehouse),$maker);$recipe->update(['quantity'=>1.5]);
        $this->invalid(fn()=>app(ApprovalEngine::class)->decide($b,$reviewer,$this->requestFor($doc)->id,'Approved',null,1),'approval');
        $this->assertSame('Pending',$doc->fresh()->approval_status);$this->assertEquals(4,$this->stock($b,$ingredient,$warehouse));$this->assertEquals(0,$this->stock($b,$food,$warehouse));
    }
    public function test_no_workflow_uses_same_approved_posting_path(): void
    {
        [$b,$maker,,,$ingredient,$food,,,$main,$warehouse]=$this->setupBatch();$service=app(ProductionService::class);$data=$this->data($food,$warehouse);$doc=$service->post($b,$data,$maker);
        $this->assertSame('posted',$doc->posting_status);$this->assertSame('Approved',$doc->approval_status);$this->assertSame($doc->id,$service->post($b,$data,$maker)->id);$this->assertEquals(2,$this->stock($b,$ingredient,$warehouse));$this->assertEquals(2,$this->stock($b,$food,$warehouse));
    }
    public function test_rejection_leaves_original_batch_without_stock_effect(): void
    {
        [$b,$maker,$reviewer,,$ingredient,$food,,,$main,$warehouse]=$this->setupBatch();$this->workflow($b,[$reviewer]);
        $doc=app(ProductionService::class)->post($b,$this->data($food,$warehouse),$maker);
        app(ApprovalEngine::class)->decide($b,$reviewer,$this->requestFor($doc)->id,'Rejected','Batch not required',1);
        $this->assertSame('Rejected',$doc->fresh()->approval_status);$this->assertSame('not_posted',$doc->fresh()->posting_status);
        $this->assertEquals(4,$this->stock($b,$ingredient,$warehouse));$this->assertEquals(0,$this->stock($b,$food,$warehouse));
        $this->assertDatabaseMissing('stock_movements',['source_type'=>'restaurant_production','source_id'=>$doc->id]);
    }
    public function test_production_action_supports_branch_and_warehouse_conditions(): void
    {
        [$b,$maker,$reviewer,,$ingredient,$food,,$outlet,$main,$warehouse]=$this->setupBatch();
        $module=Module::where('slug','restaurant')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','production')->firstOrFail();
        $policy=app(ApprovalPolicyResolver::class);$conditions=$policy->normalize($b,Actions::PRODUCTION,['branch_id'=>$outlet->id,'warehouse_id'=>$warehouse->id,'min_total'=>'100']);
        $w=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'scope_key'=>'action:'.Str::uuid(),'action_key'=>Actions::PRODUCTION,'conditions'=>json_encode($conditions),'priority'=>100,'name'=>'Outlet batch review','is_enabled'=>true]);
        $w->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
        $doc=app(ProductionService::class)->post($b,$this->data($food,$warehouse),$maker);
        $this->assertSame('Pending',$doc->approval_status);$this->assertEquals($w->id,$this->requestFor($doc)->workflow_id);
    }

}

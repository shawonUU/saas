<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,ChildMenu,Menu,Module,User};
use App\Models\Configurations\{Product,Variant,RecipeItem};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Configurations\Approval\CatalogApprovalService;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DocumentCatalogApprovalTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(string $name='catalog-approval'): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>$name.'-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>'Master shop','domain'=>$name.'-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $ownerRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $staffRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $maker=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$owner->id,'role_id'=>$ownerRole->id,'name'=>'Owner','email'=>$owner->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $approval=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$approval->id)->where('slug','pending-approvals')->firstOrFail();
        $approvers=[];
        foreach([1,2] as $n){
            $u=User::create(['name'=>'Reviewer '.$n,'email'=>$name.'-review-'.$n.'@test.local','approval_status'=>'Approved']);
            $person=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$staffRole->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
            BusinessUserAccess::create(['business_user_id'=>$person->id,'module_id'=>$approval->id,'menu_id'=>$menu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);$approvers[]=$person;
        }
        return [$b,$maker,...$approvers];
    }
    private function workflow(Business $b,string $slug,array $people): ApprovalWorkflow
    {
        $campaign=$slug==='campaigns';
        $module=Module::where('slug',$campaign?'ecommerce':'configurations')->firstOrFail();
        $menu=Menu::where('module_id',$module->id)->where('slug',$campaign?'online-marketing':$slug)->firstOrFail();
        $child=$campaign?ChildMenu::where('menu_id',$menu->id)->where('slug','campaigns')->firstOrFail():null;
        $flow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'child_menu_id'=>$child?->id,'scope_key'=>$child?'child:'.$child->id:'menu:'.$menu->id,'name'=>$slug,'is_enabled'=>true]);
        foreach($people as $i=>$person)$flow->steps()->create(['business_id'=>$b->id,'step_order'=>$i+1,'approver_user_id'=>$person->id]);
        return $flow;
    }
    private function queue(object $doc): ApprovalRequest {return ApprovalRequest::where('business_id',$doc->business_id)->where('subject_table','catalog_change_requests')->where('subject_id',(string)$doc->id)->firstOrFail();}
    private function decide($b,$actor,$doc,$status='Approved',$step=1): void {app(ApprovalEngine::class)->decide($b,$actor,$this->queue($doc)->id,$status,null,$step);}
    private function fails(callable $fn): void {try{$fn();$this->fail('Expected validation failure');}catch(ValidationException $e){$this->assertNotEmpty($e->errors());}}
    private function payload(string $sku='FLOUR',float $opening=10): array {
        return ['name'=>$sku,'sku'=>$sku,'price'=>100,'cost'=>40,'track_stock'=>1,'is_active'=>1,'variants'=>[['price'=>100,'cost'=>40,'opening_stock'=>$opening]]];
    }
    private function product(Business $b,string $sku,bool $ingredient=false): Variant {
        $p=Product::create(['business_id'=>$b->id,'sku'=>$sku,'name'=>$sku,'price'=>100,'cost'=>40,'track_stock'=>true,'is_ingredient'=>$ingredient,'is_active'=>true,'approval_status'=>'Approved']);
        return Variant::create(['business_id'=>$b->id,'product_id'=>$p->id,'sku'=>$sku.'-V001','price'=>100,'cost'=>40,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
    }
    public function test_product_and_variant_exist_before_approval_but_opening_posts_only_at_final_step(): void {
        [$b,$maker,$first,$second]=$this->fixture();$this->workflow($b,'products',[$first,$second]);$service=app(CatalogApprovalService::class);
        $d=$service->submit($b,$maker,'products','create',$this->payload());$p=Product::findOrFail($d->record_id);$v=$p->variants()->firstOrFail();
        $this->assertSame('Pending',$p->approval_status);$this->assertFalse((bool)$p->is_active);$this->assertFalse((bool)$v->is_active);$this->assertEquals(0,$v->stock);
        $this->assertDatabaseMissing('stock_movements',['business_id'=>$b->id,'source_type'=>'opening','source_id'=>$v->id]);$this->assertDatabaseMissing('journals',['business_id'=>$b->id,'source_type'=>'opening','source_id'=>$v->id]);
        $this->fails(fn()=>DB::transaction(fn()=>app(Inventory::class)->move($b,$v,1,'opening',40,'opening',$v->id)));
        $this->decide($b,$first,$d);$this->assertEquals(0,$v->fresh()->stock);$this->assertSame('Pending',$p->fresh()->approval_status);
        $this->decide($b,$second,$d,'Approved',2);$this->assertSame('Approved',$p->fresh()->approval_status);$this->assertTrue((bool)$v->fresh()->is_active);$this->assertEquals(10,$v->fresh()->stock);
        $this->assertDatabaseHas('journals',['business_id'=>$b->id,'source_type'=>'opening','source_id'=>$v->id]);
        $this->assertEquals(1,DB::table('stock_movements')->where('business_id',$b->id)->where('source_type','opening')->where('source_id',$v->id)->count());
        $this->fails(fn()=>$this->decide($b,$second,$d,'Approved',2));
        $this->fails(fn()=>DB::transaction(fn()=>app(Inventory::class)->move($b,$v,1,'opening',40,'opening',$v->id)));
    }
    public function test_rejected_product_is_not_activated_or_posted(): void {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'products',[$first]);$service=app(CatalogApprovalService::class);
        $d=$service->submit($b,$maker,'products','create',$this->payload());$p=Product::findOrFail($d->record_id);$v=$p->variants()->firstOrFail();
        $this->decide($b,$first,$d,'Rejected');$this->assertSame('Rejected',$p->fresh()->approval_status);$this->assertFalse((bool)$v->fresh()->is_active);$this->assertEquals(0,$v->fresh()->stock);
        $this->assertDatabaseMissing('journals',['business_id'=>$b->id,'source_type'=>'opening','source_id'=>$v->id]);
    }
    public function test_product_price_update_and_new_variant_opening_wait_for_approval(): void {
        [$b,$maker,$first]=$this->fixture();$service=app(CatalogApprovalService::class);$v=$this->product($b,'RICE');$this->workflow($b,'products',[$first]);
        $data=$this->payload('RICE',0);$data['price']=150;$data['variants']=[['id'=>$v->id,'price'=>150,'cost'=>40],['price'=>160,'cost'=>50,'opening_stock'=>4]];
        $d=$service->submit($b,$maker,'products','update',$data,$v->product_id);
        $this->assertEquals(100,$v->fresh()->price);$this->assertEquals(1,$v->product->variants()->count());
        $this->fails(fn()=>$service->submit($b,$maker,'products','delete',[],$v->product_id));
        $this->decide($b,$first,$d);$this->assertEquals(150,$v->fresh()->price);$new=$v->product->variants()->where('id','!=',$v->id)->firstOrFail();$this->assertEquals(4,$new->stock);
    }
    public function test_workflow_disabled_posts_opening_in_same_request(): void {
        [$b,$maker]=$this->fixture();$d=app(CatalogApprovalService::class)->submit($b,$maker,'products','create',$this->payload('AUTO',5));
        $this->assertSame('Approved',$d->approval_status);$this->assertSame('posted',$d->posting_status);$this->assertEquals(5,Product::findOrFail($d->record_id)->variants()->firstOrFail()->stock);
        $this->assertDatabaseCount('approval_requests',0);
    }
    public function test_ingredient_assignment_is_a_revision_not_a_live_flag_change(): void {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'ingredients',[$first]);$v=$this->product($b,'OIL');$service=app(CatalogApprovalService::class);
        $d=$service->submit($b,$maker,'ingredients','create',['product_id'=>$v->product_id]);$this->assertFalse((bool)$v->product->fresh()->is_ingredient);
        $this->decide($b,$first,$d);$this->assertTrue((bool)$v->product->fresh()->is_ingredient);
    }
    public function test_recipe_create_and_edit_keep_live_recipe_unchanged_until_final_approval(): void {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'recipes',[$first]);$food=$this->product($b,'BREAD');$ing=$this->product($b,'FLOUR',true);$service=app(CatalogApprovalService::class);
        $data=['food_variant_id'=>$food->id,'ingredient_variant_id'=>$ing->id,'quantity'=>0.5];$d=$service->submit($b,$maker,'recipes','create',$data);
        $this->assertDatabaseCount('recipe_items',0);$this->fails(fn()=>$service->submit($b,$maker,'recipes','create',$data));$this->decide($b,$first,$d);
        $row=RecipeItem::where('business_id',$b->id)->firstOrFail();$this->assertEquals(0.5,$row->quantity);$data['quantity']=0.75;
        $edit=$service->submit($b,$maker,'recipes','update',$data,$row->id);$this->assertEquals(0.5,$row->fresh()->quantity);$this->decide($b,$first,$edit);$this->assertEquals(0.75,$row->fresh()->quantity);
        $delete=$service->submit($b,$maker,'recipes','delete',[],$row->id);$this->decide($b,$first,$delete,'Rejected');$this->assertNotNull($row->fresh());
    }
    public function test_recipe_dependency_is_revalidated_when_ingredient_flag_changes(): void {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'recipes',[$first]);$food=$this->product($b,'BREAD');$ing=$this->product($b,'FLOUR',true);$service=app(CatalogApprovalService::class);
        $d=$service->submit($b,$maker,'recipes','create',['food_variant_id'=>$food->id,'ingredient_variant_id'=>$ing->id,'quantity'=>0.5]);
        $service->submit($b,$maker,'ingredients','delete',[],$ing->product_id);$this->fails(fn()=>$this->decide($b,$first,$d));$this->assertSame('Pending',$this->queue($d)->fresh()->approval_status);$this->assertDatabaseCount('recipe_items',0);
    }
}

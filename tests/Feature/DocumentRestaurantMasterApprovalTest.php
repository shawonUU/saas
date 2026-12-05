<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,ChildMenu,Menu,Module,User};
use App\Models\Configurations\{DiningArea,DiningTable,KitchenStation,Product};
use App\Models\Public\Business\Admin\Configurations\Modifiers\Modifier;
use App\Models\Retail\Campaign;
use App\Services\Public\Business\Admin\Restaurant\Dining\Reservations\ReservationService;
use Illuminate\Support\Str;
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalRegistry;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DocumentRestaurantMasterApprovalTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(string $name='restaurant-master'): array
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
    private function queue(object $doc): ApprovalRequest {return ApprovalRequest::where('business_id',$doc->business_id)->where('subject_table','master_data_requests')->where('subject_id',(string)$doc->id)->firstOrFail();}
    private function decide($b,$actor,$doc,$status='Approved',$step=1): void {app(ApprovalEngine::class)->decide($b,$actor,$this->queue($doc)->id,$status,null,$step);}
    private function fails(callable $fn): void {try{$fn();$this->fail('Expected validation failure');}catch(ValidationException $e){$this->assertNotEmpty($e->errors());}}
    public function test_pending_dining_area_cannot_be_used_by_a_new_table(): void
    {
        [$b,$maker,$first,$second]=$this->fixture();$this->workflow($b,'dining-areas',[$first,$second]);$service=app(MasterDataApprovalService::class);
        $doc=$service->submit($b,$maker,'dining-areas','create',['name'=>'Garden','is_active'=>true]);
        $area=DiningArea::findOrFail($doc->record_id);$this->assertFalse($area->is_active);$this->assertSame('Pending',$area->approval_status);
        $values=['name'=>'Table 1','dining_area_id'=>$area->id,'capacity'=>4,'is_active'=>true];
        $this->fails(fn()=>$service->submit($b,$maker,'tables','create',$values));
        $this->decide($b,$first,$doc);$this->assertFalse($area->fresh()->is_active);
        $this->decide($b,$second,$doc,'Approved',2);$this->assertTrue($area->fresh()->is_active);
        $table=$service->submit($b,$maker,'tables','create',$values);$this->assertSame('Approved',$table->approval_status);
        $this->assertTrue(DiningTable::findOrFail($table->record_id)->is_active);
    }
    public function test_table_change_revalidates_a_new_reservation_at_final_approval(): void
    {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'tables',[$first]);$service=app(MasterDataApprovalService::class);
        $area=DiningArea::create(['business_id'=>$b->id,'name'=>'Garden']);
        $table=DiningTable::create(['business_id'=>$b->id,'name'=>'Table 1','dining_area_id'=>$area->id,'capacity'=>4]);
        $doc=$service->submit($b,$maker,'tables','update',['capacity'=>2],$table->id);
        $this->assertEquals(4,$table->fresh()->capacity);
        app(ReservationService::class)->save($b,['request_key'=>(string)Str::uuid(),'dining_table_id'=>$table->id,'customer_name'=>'Guest','guest_count'=>4,'starts_at'=>today()->addDay()->setTime(18,0),'ends_at'=>today()->addDay()->setTime(19,0)]);
        $this->fails(fn()=>$this->decide($b,$first,$doc));
        $this->assertSame('Pending',$this->queue($doc)->fresh()->approval_status);$this->assertEquals(4,$table->fresh()->capacity);
        $this->decide($b,$maker,$doc,'Cancelled');
    }
    public function test_dining_area_deactivation_with_active_table_is_rejected_before_submission(): void
    {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'dining-areas',[$first]);$service=app(MasterDataApprovalService::class);
        $area=DiningArea::create(['business_id'=>$b->id,'name'=>'Garden']);
        DiningTable::create(['business_id'=>$b->id,'name'=>'Table 1','dining_area_id'=>$area->id,'capacity'=>4]);
        $this->fails(fn()=>$service->submit($b,$maker,'dining-areas','update',['is_active'=>false],$area->id));
        $this->assertTrue($area->fresh()->is_active);$this->assertDatabaseCount('approval_requests',0);
    }
    public function test_station_deactivation_is_revalidated_when_a_product_is_assigned(): void
    {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'kitchen-stations',[$first]);$service=app(MasterDataApprovalService::class);
        $station=KitchenStation::create(['business_id'=>$b->id,'name'=>'Grill']);
        $doc=$service->submit($b,$maker,'kitchen-stations','delete',[],$station->id);
        Product::create(['business_id'=>$b->id,'sku'=>'FOOD-1','name'=>'Food','kitchen_station_id'=>$station->id,'is_active'=>true,'approval_status'=>'Approved']);
        $this->fails(fn()=>$this->decide($b,$first,$doc));
        $this->assertTrue($station->fresh()->is_active);$this->assertSame('Pending',$this->queue($doc)->fresh()->approval_status);
    }
    public function test_modifier_price_remains_live_until_final_approval_and_duplicate_is_blocked(): void
    {
        [$b,$maker,$first]=$this->fixture();$service=app(MasterDataApprovalService::class);
        $modifier=Modifier::create(['business_id'=>$b->id,'name'=>'Cheese','price'=>20]);$this->workflow($b,'modifiers',[$first]);
        $doc=$service->submit($b,$maker,'modifiers','update',['price'=>35],$modifier->id);
        $this->assertEquals(20,$modifier->fresh()->price);
        $this->fails(fn()=>$service->submit($b,$maker,'modifiers','delete',[],$modifier->id));
        $this->decide($b,$first,$doc);$this->assertEquals(35,$modifier->fresh()->price);
        $delete=$service->submit($b,$maker,'modifiers','delete',[],$modifier->id);$this->decide($b,$first,$delete,'Rejected');
        $this->assertTrue($modifier->fresh()->is_active);
    }
    public function test_campaign_uses_ecommerce_child_scope_and_toggle_is_deferred(): void
    {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'campaigns',[$first]);$service=app(MasterDataApprovalService::class);
        $doc=$service->submit($b,$maker,'campaigns','create',['name'=>'Winter offer','is_active'=>true,'starts_at'=>today()->toDateTimeString(),'ends_at'=>today()->addDays(7)->toDateTimeString()]);
        $campaign=Campaign::findOrFail($doc->record_id);$this->assertFalse($campaign->is_active);$this->assertSame('ecommerce.online-marketing.campaigns.change',$this->queue($doc)->action_key);
        $this->decide($b,$first,$doc);$this->assertTrue($campaign->fresh()->is_active);
        $change=$service->toggleCampaign($b,$maker,$campaign->id);$this->assertTrue($campaign->fresh()->is_active);
        $this->decide($b,$first,$change);$this->assertFalse($campaign->fresh()->is_active);
        $this->assertSame('Approved',$campaign->fresh()->approval_status);
    }
}

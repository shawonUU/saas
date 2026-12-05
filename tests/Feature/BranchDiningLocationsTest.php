<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,ChildMenu,Menu,Module,User};
use App\Models\Configurations\{DiningArea,DiningTable};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalPolicyResolver};
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,BranchMembershipService,RestaurantBranch};
use App\Services\Public\Business\Admin\Restaurant\Dining\Reservations\ReservationService;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantPosService;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BranchDiningLocationsTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $u=User::create(['name'=>'Owner','email'=>'dining-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$u->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>'Dining branches','domain'=>'branch-dining','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $ownerRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $staffRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $owner=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$ownerRole->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $module=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','pending-approvals')->firstOrFail();
        $staff=[];
        foreach([1,2] as $n){
            $s=User::create(['name'=>'Reviewer '.$n,'email'=>'dining-review-'.$n.'@test.local','approval_status'=>'Approved']);
            $person=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$s->id,'role_id'=>$staffRole->id,'name'=>$s->name,'email'=>$s->email,'password'=>'secret-secret','approval_status'=>'Approved']);
            BusinessUserAccess::create(['business_user_id'=>$person->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);$staff[]=$person;
        }
        $access=app(BranchAccess::class);$primary=$access->ensureDefault($b);
        $master=app(MasterDataApprovalService::class);
        $new=$master->submit($b,$owner,'branch','create',['code'=>'OUTLET','name'=>'Outlet','is_active'=>true]);
        $outlet=$access->active($b)->findOrFail($new->record_id);
        app(BranchMembershipService::class)->submit($b,$owner,$staff[0]->id,[(int)$primary->id,(int)$outlet->id],false);
        $area=DiningArea::create(['business_id'=>$b->id,'name'=>'Primary dining']);
        $table=DiningTable::create(['business_id'=>$b->id,'dining_area_id'=>$area->id,'name'=>'Primary table','capacity'=>4]);
        $outletArea=DiningArea::create(['business_id'=>$b->id,'branch_id'=>$outlet->id,'name'=>'Outlet dining']);
        $outletTable=DiningTable::create(['business_id'=>$b->id,'dining_area_id'=>$outletArea->id,'name'=>'Outlet table','capacity'=>4]);
        return [$b,$owner,$staff[0],$staff[1],$primary,$outlet,$area,$table,$outletArea,$outletTable];
    }
    private function reservation($table): array
    {return ['request_key'=>(string)Str::uuid(),'dining_table_id'=>$table->id,'customer_name'=>'Branch guest','guest_count'=>2,'starts_at'=>now()->addHour(),'ends_at'=>now()->addHours(2)];}
    private function base(Business $b): string {return 'http://admin.'.$b->domain.'.'.config('saas.domain');}
    public function test_area_and_table_inherit_immutable_branch(): void
    {
        [$b,$owner,,,$primary,$outlet,$area,$table,$outletArea,$outletTable]=$this->fixture();
        $this->assertEquals($primary->id,$area->branch_id);$this->assertEquals($primary->id,$table->branch_id);$this->assertEquals($outlet->id,$outletTable->branch_id);
        request()->attributes->set('current_branch',$outlet);
        $service=app(MasterDataApprovalService::class);
        try{$service->submit($b,$owner,'tables','create',['name'=>'Wrong table','capacity'=>4,'dining_area_id'=>$area->id,'is_active'=>true]);$this->fail('Foreign branch area accepted.');}
        catch(ValidationException $e){$this->assertArrayHasKey('dining_area_id',$e->errors());}
        $this->expectException(ValidationException::class);$outletTable->update(['dining_area_id'=>$area->id]);
    }
    public function test_branch_specific_master_approval_can_be_reviewed_from_another_workspace(): void
    {
        [$b,$owner,$reviewer,$unassigned,$primary,$outlet]=$this->fixture();
        $module=Module::where('slug','configurations')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','dining-areas')->firstOrFail();
        $action='configurations.dining-areas.change';$conditions=app(ApprovalPolicyResolver::class)->normalize($b,$action,['branch_id'=>$outlet->id]);
        $workflow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'scope_key'=>'action:'.Str::uuid(),'name'=>'Outlet dining review','action_key'=>$action,'conditions'=>json_encode($conditions),'priority'=>100,'is_enabled'=>true]);
        $workflow->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
        request()->attributes->set('current_branch',$outlet);
        $doc=app(MasterDataApprovalService::class)->submit($b,$owner,'dining-areas','create',['name'=>'Roof dining','is_active'=>true,'branch_id'=>$primary->id]);
        $area=DiningArea::findOrFail($doc->record_id);$this->assertEquals($outlet->id,$area->branch_id);$this->assertFalse($area->is_active);
        $request=ApprovalRequest::where('subject_table','master_data_requests')->where('subject_id',(string)$doc->id)->firstOrFail();
        $this->assertSame('Pending',$request->approval_status);
        $this->assertEquals(0,app(BranchAccess::class)->scopeApprovals(ApprovalRequest::where('business_id',$b->id),$b,$unassigned)->whereKey($request->id)->count());
        request()->attributes->set('current_branch',$primary);app(ApprovalEngine::class)->decide($b,$reviewer,$request->id,'Approved',null,1);
        $this->assertTrue($area->fresh()->is_active);$this->assertEquals($outlet->id,$area->fresh()->branch_id);
        $this->assertDatabaseCount('stock_movements',0);$this->assertDatabaseCount('journals',0);
    }
    public function test_reservation_cannot_read_or_edit_other_branch_even_with_request_key(): void
    {
        [$b,$owner,,,$primary,$outlet,,$table,, $outletTable]=$this->fixture();$this->actingAs($owner,'business_admin');
        request()->attributes->set('current_branch',$outlet);$service=app(ReservationService::class);$data=$this->reservation($outletTable);$r=$service->save($b,$data);
        $this->assertEquals($outlet->id,$r->branch_id);$this->assertEquals($r->id,$service->save($b,$data)->id);
        request()->attributes->set('current_branch',$primary);
        foreach([fn()=>$service->save($b,['status'=>'cancelled'],$r->id),fn()=>$service->save($b,$data)] as $call){try{$call();$this->fail('Cross-branch reservation accepted.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}}
        $this->assertSame('confirmed',$r->fresh()->status);
        request()->attributes->set('current_branch',$outlet);$this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);$service->save($b,$this->reservation($table));
    }
    public function test_each_pos_workspace_lists_only_its_own_tables(): void
    {
        [$b,$owner,,,$primary,$outlet,,$table,,$outletTable]=$this->fixture();$base=$this->base($b);$this->actingAs($owner,'business_admin');
        $response=$this->getJson($base.'/sales/restaurant-pos/tables')->assertOk();
        $this->assertContains($table->id,array_column($response->json('tables'),'id'));
        $this->assertNotContains($outletTable->id,array_column($response->json('tables'),'id'));
        $this->post($base.'/branch-context/switch',['branch_id'=>$outlet->id])->assertRedirect();
        $secondary=$this->getJson($base.'/sales/restaurant-pos/tables')->assertOk();
        $this->assertContains($outletTable->id,array_column($secondary->json('tables'),'id'));
        $this->assertNotContains($table->id,array_column($secondary->json('tables'),'id'));
        $this->getJson($base.'/sales/restaurant-pos/tables',['X-Branch-Context'=>(string)$primary->id])->assertStatus(409);
    }
    public function test_reservation_table_map_and_stale_form_are_branch_scoped(): void
    {
        [$b,$owner,,,$primary,$outlet,,$table,,$outletTable]=$this->fixture();$base=$this->base($b);$this->actingAs($owner,'business_admin');
        $this->post($base.'/branch-context/switch',['branch_id'=>$outlet->id])->assertRedirect();
        $this->get($base.'/restaurant/dining/table-map')->assertOk()->assertViewHas('tables',fn($tables)=>$tables->modelKeys()===[$outletTable->id])->assertViewHas('posAvailable',false);
        $this->postJson($base.'/restaurant/dining/reservations',$this->reservation($outletTable)+['branch_context_id'=>$primary->id])->assertUnprocessable();
        $this->assertDatabaseCount('restaurant_reservations',0);
        $this->post($base.'/restaurant/dining/reservations',$this->reservation($outletTable)+['branch_context_id'=>$outlet->id])->assertRedirect();
        $this->assertDatabaseHas('restaurant_reservations',['business_id'=>$b->id,'branch_id'=>$outlet->id,'dining_table_id'=>$outletTable->id]);
    }
    public function test_multi_branch_legacy_reservation_workflow_fails_closed(): void
    {
        [$b,$owner,$reviewer,,,$outlet,,,,$outletTable]=$this->fixture();$module=Module::where('slug','restaurant')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','dining')->firstOrFail();$child=ChildMenu::where('menu_id',$menu->id)->where('slug','reservations')->firstOrFail();
        $workflow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'child_menu_id'=>$child->id,'scope_key'=>'child:'.$child->id,'name'=>'Reservation review','is_enabled'=>true]);
        $workflow->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
        $this->actingAs($owner,'business_admin');request()->attributes->set('current_branch',$outlet);
        try{app(ReservationService::class)->save($b,$this->reservation($outletTable));$this->fail('Legacy workflow was bypassed.');}catch(ValidationException $e){$this->assertArrayHasKey('approval',$e->errors());}
        $this->assertDatabaseCount('restaurant_reservations',0);
    }
}

<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User};
use App\Models\Configurations\{Supplier,Currency,Category};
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

class DocumentMasterDataApprovalTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(string $name='master'): array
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
        $module=Module::where('slug','configurations')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug',$slug)->firstOrFail();
        $flow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'scope_key'=>'menu:'.$menu->id,'name'=>$slug,'is_enabled'=>true]);
        foreach($people as $i=>$person)$flow->steps()->create(['business_id'=>$b->id,'step_order'=>$i+1,'approver_user_id'=>$person->id]);
        return $flow;
    }
    private function queue(object $doc): ApprovalRequest {return ApprovalRequest::where('business_id',$doc->business_id)->where('subject_table','master_data_requests')->where('subject_id',(string)$doc->id)->firstOrFail();}
    private function decide($b,$actor,$doc,$status='Approved',$step=1): void {app(ApprovalEngine::class)->decide($b,$actor,$this->queue($doc)->id,$status,null,$step);}
    private function fails(callable $fn): void {try{$fn();$this->fail('Expected validation failure');}catch(ValidationException $e){$this->assertNotEmpty($e->errors());}}
    public function test_create_saves_original_inactive_until_final_step(): void
    {
        [$b,$maker,$first,$second]=$this->fixture();$this->workflow($b,'suppliers',[$first,$second]);$service=app(MasterDataApprovalService::class);
        $doc=$service->submit($b,$maker,'suppliers','create',['name'=>'ABC','is_active'=>true]);
        $row=Supplier::findOrFail($doc->record_id);$this->assertSame('Pending',$row->approval_status);$this->assertFalse($row->is_active);
        $this->assertSame('Pending',$doc->approval_status);$this->assertDatabaseCount('journals',0);
        try{$this->decide($b,$second,$doc);$this->fail('Out of order approval accepted');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->decide($b,$first,$doc);$this->assertFalse($row->fresh()->is_active);
        $this->decide($b,$second,$doc,'Approved',2);$this->assertTrue($row->fresh()->is_active);$this->assertSame('Approved',$row->fresh()->approval_status);
        $this->assertSame('Approved',$this->queue($doc)->fresh()->approval_status);$this->assertDatabaseCount('journals',0);
        $this->fails(fn()=>$this->decide($b,$second,$doc,'Approved',2));
    }
    public function test_updates_keep_live_values_and_duplicate_change_is_blocked(): void
    {
        [$b,$maker,$first]=$this->fixture();$s=app(MasterDataApprovalService::class);
        $row=Supplier::create(['business_id'=>$b->id,'name'=>'Old name']);$this->workflow($b,'suppliers',[$first]);
        $doc=$s->submit($b,$maker,'suppliers','update',['name'=>'New name','is_active'=>true],$row->id);
        $this->assertSame('Old name',$row->fresh()->name);$this->assertTrue($row->fresh()->is_active);
        $this->fails(fn()=>$s->submit($b,$maker,'suppliers','delete',[],$row->id));
        $this->decide($b,$first,$doc);$this->assertSame('New name',$row->fresh()->name);
        $next=$s->submit($b,$maker,'suppliers','update',['name'=>'Third name','is_active'=>true],$row->id);$this->decide($b,$first,$next,'Rejected');$this->assertSame('New name',$row->fresh()->name);
    }
    public function test_delete_is_deferred_and_rejection_keeps_master_live(): void
    {
        [$b,$maker,$first]=$this->fixture();$s=app(MasterDataApprovalService::class);$this->workflow($b,'suppliers',[$first]);
        $row=Supplier::create(['business_id'=>$b->id,'name'=>'Existing']);$doc=$s->submit($b,$maker,'suppliers','delete',[],$row->id);
        $this->assertNotNull($row->fresh());$this->decide($b,$first,$doc,'Rejected');$this->assertNotNull($row->fresh());
        $doc=$s->submit($b,$maker,'suppliers','delete',[],$row->id);$this->decide($b,$first,$doc);
        $this->assertNull(Supplier::find($row->id));$this->assertNotNull(Supplier::withTrashed()->find($row->id)->deleted_at);
    }
    public function test_default_currency_changes_only_on_final_approval(): void
    {
        [$b,$maker,$first]=$this->fixture();$s=app(MasterDataApprovalService::class);
        $old=Currency::create(['business_id'=>$b->id,'name'=>'Taka','currency_code'=>'BDT','symbol'=>'Tk','exchange_rate'=>1,'is_default'=>true]);$this->workflow($b,'currencies',[$first]);
        $doc=$s->submit($b,$maker,'currencies','create',['name'=>'Dollar','currency_code'=>'usd','symbol'=>'$','exchange_rate'=>120,'is_default'=>true,'is_active'=>true]);
        $new=Currency::findOrFail($doc->record_id);$this->assertTrue($old->fresh()->is_default);$this->assertFalse($new->is_default);
        $this->decide($b,$first,$doc);$this->assertFalse($old->fresh()->is_default);$this->assertTrue($new->fresh()->is_default);
    }
    public function test_stale_snapshot_cannot_approve_but_can_cancel(): void
    {
        [$b,$maker,$first]=$this->fixture();$s=app(MasterDataApprovalService::class);$this->workflow($b,'suppliers',[$first]);
        $row=Supplier::create(['business_id'=>$b->id,'name'=>'Old']);$doc=$s->submit($b,$maker,'suppliers','update',['name'=>'Requested'], $row->id);
        $row->update(['name'=>'Changed elsewhere']);$this->fails(fn()=>$this->decide($b,$first,$doc));
        $this->decide($b,$maker,$doc,'Cancelled');$this->assertSame('Changed elsewhere',$row->fresh()->name);
    }
    public function test_no_workflow_auto_approves_and_legacy_trigger_scope_is_retired(): void
    {
        [$b,$maker]=$this->fixture();$s=app(MasterDataApprovalService::class);
        $doc=$s->submit($b,$maker,'suppliers','create',['name'=>'New','is_active'=>true]);
        $this->assertSame('Approved',$doc->approval_status);$this->assertSame('Approved',Supplier::findOrFail($doc->record_id)->approval_status);
        $this->assertDatabaseCount('approval_requests',0);$this->assertCount(0,app(ApprovalRegistry::class)->triggerTables());
    }
    public function test_pending_category_cannot_be_used_for_subcategory(): void
    {
        [$b,$maker,$first]=$this->fixture();$s=app(MasterDataApprovalService::class);$this->workflow($b,'categories',[$first]);
        $doc=$s->submit($b,$maker,'categories','create',['name'=>'Pending category','is_active'=>true]);
        $this->fails(fn()=>$s->submit($b,$maker,'sub-categories','create',['name'=>'Child','category_id'=>$doc->record_id,'is_active'=>true]));
        $this->decide($b,$first,$doc,'Rejected');$this->assertSame('Rejected',Category::findOrFail($doc->record_id)->approval_status);
    }
}

<?php
namespace App\Services\Public\Business\Admin\Approval\Core;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalScopeResolver;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Document creation, submission, decisions and posting are local atomic transactions. */
class ApprovalEngine
{
    private ?array $grant=null;
    public function __construct(private ApprovalActionRegistry $registry, private ApprovalScopeResolver $resolver) {}
    public function ready(): void
    {
        if(!Schema::hasColumn('approval_requests','submission_permission'))$this->fail('Run the final branch security migration before submitting.');
        if(!Schema::hasTable('branch_day_settings')||!Schema::hasColumn('approval_requests','execution_branch_dates'))$this->fail('Run the branch operational day migration before submitting.');
        if(!Schema::hasTable('branch_variant_settings')||!Schema::hasTable('branch_variant_requests'))$this->fail('Run the branch variant settings migration before submitting.');
        foreach(['config_dining_areas'=>['branch_id'],'config_dining_tables'=>['branch_id'],'restaurant_reservations'=>['branch_id'],'purchase_orders'=>['branch_id','warehouse_id'],'purchases'=>['branch_id','warehouse_id'],'expenses'=>['branch_id'],'journals'=>['branch_id'],'payments'=>['branch_id'],'orders'=>['branch_id','warehouse_id'],'returns'=>['branch_id','warehouse_id'],'sales_action_requests'=>['branch_id','warehouse_id'],'finance_payment_requests'=>['branch_id','warehouse_id'],'delivery_change_requests'=>['branch_id','warehouse_id'],'gateway_settlement_requests'=>['branch_id','warehouse_id']] as $table=>$fields)foreach($fields as $field)if(!Schema::hasColumn($table,$field))$this->fail('Complete the branch operations migrations before submitting.');
        if (!Schema::hasColumn('approval_requests','current_assignee_id') || !Schema::hasTable('approval_workflow_versions') || !Schema::hasColumn('approval_requests','action_key') || !Schema::hasColumn('approval_requests','step_snapshot') || !Schema::hasColumn('purchase_orders','request_key') || !Schema::hasColumn('purchases','posting_status') || !Schema::hasColumn('purchase_items','purchase_order_item_id')) $this->fail('Run all document approval migrations including Phase 6 before submitting.');
    }
    private function fail(string $message): never { throw ValidationException::withMessages(['approval'=>$message]); }
    public function lockBusiness(Business $business): void { Business::whereKey($business->id)->lockForUpdate()->firstOrFail(); }
    public function actor(Business $business, BusinessUser $actor): BusinessUser
    {
        if ((int)$actor->business_id!==(int)$business->id) abort(403);
        $user=BusinessUser::where('business_id',$business->id)->where('is_active',true)->where('approval_status','Approved')->find($actor->id);
        if (!$user) abort(403);
        return $user;
    }
    public function authorize(Business $business,BusinessUser $actor,string $action,string $permission): void
    {
        if (!in_array($permission,['create','update','delete'],true)) abort(403);
        $actor=$this->actor($business,$actor);$d=$this->registry->definition($action);
        $branches=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class);
        if(!$branches->scopedAction($action))$branches->assertBusinessWide($business,$actor);
        $tree=app(BusinessNavigation::class)->forBusiness($business,$actor);
        $module=$tree->firstWhere('slug',$d['module']);$menu=$module?->menus->firstWhere('slug',$d['menu']);
        $child=isset($d['child']) ? $menu?->children->firstWhere('slug',$d['child']) : null;
        if($action==='configurations.warehouse.change'){
            // Old Settings > Locations > Warehouses grants remain valid for the same canonical action.
            $settings=$tree->firstWhere('slug','settings');$locations=$settings?->menus->firstWhere('slug','locations');$warehouse=$locations?->children->firstWhere('slug','warehouses');
            if($warehouse&&($actor->isOwnerOf($business)||$actor->accesses()->where('module_id',$settings->id)->where('menu_id',$locations->id)->where('child_menu_id',$warehouse->id)->where('is_active',true)->where('approval_status','Approved')->where('can_view',true)->where('can_'.$permission,true)->exists()))return;
        }
        abort_unless($menu && (isset($d['child']) ? $child !== null : $menu->children->isEmpty()),403);
        if (!$actor->isOwnerOf($business)) {
            $query=$actor->accesses()->where('module_id',$module->id)->where('menu_id',$menu->id)->where('is_active',true)->where('approval_status','Approved')->where('can_view',true)->where('can_'.$permission,true);
            $child ? $query->where('child_menu_id',$child->id) : $query->whereNull('child_menu_id');
            abort_unless($query->exists(),403);
        }
    }
    public function submit(Business $business,BusinessUser $actor,string $action,int $id,string $permission='create'): void
    {
        $this->ready();
        DB::transaction(function()use($business,$actor,$action,$id,$permission){
            $this->lockBusiness($business);$this->authorize($business,$actor,$action,$permission);
            $def=$this->registry->definition($action);$service=$this->registry->service($action);
            $row=DB::table($def['table'])->where('business_id',$business->id)->where('id',$id)->lockForUpdate()->first();
            if (!$row) abort(404);
            app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->assertSubject($business,$actor,$action,$id,true);
            if ($action===ApprovalActionRegistry::EMPLOYEE && ($permission!==$row->operation||(int)$row->requested_by!==(int)$actor->id)) abort(403,'Employee request mismatch.');
            if ($action===ApprovalActionRegistry::ATTENDANCE && ($permission!=='create'||(int)$row->requested_by!==(int)$actor->id)) abort(403,'Attendance request mismatch.');
            if ($def['table']==='branch_variant_requests' && ($permission!=='update'||(int)$row->requested_by!==(int)$actor->id)) abort(403,'Branch catalog request mismatch.');
            if ($def['table']==='branch_pos_setting_requests' && ($permission!=='update'||(int)$row->requested_by!==(int)$actor->id)) abort(403,'POS settings request mismatch.');
            if ($def['table']==='branch_access_requests' && ($permission!=='update'||(int)$row->requested_by!==(int)$actor->id||!$actor->isOwnerOf($business))) abort(403,'Branch access request mismatch.');
            if ($def['table']==='master_data_requests' && ($action!==\App\Services\Public\Business\Admin\Configurations\Approval\MasterDataRegistry::action($row->master_slug)||$permission!==$row->operation||(int)$row->requested_by!==(int)$actor->id)) abort(403,'Master request action mismatch.');
            if ($def['table']==='catalog_change_requests' && ($action!==\App\Services\Public\Business\Admin\Configurations\Approval\CatalogApprovalService::action($row->scope)||$permission!==$row->operation||(int)$row->requested_by!==(int)$actor->id)) abort(403,'Catalog request action mismatch.');
            $existing=ApprovalRequest::where('business_id',$business->id)->where('subject_table',$def['table'])->where('subject_id',(string)$id)->first();
            if ($existing) $this->fail('This document has already been submitted.');
            $snapshot=$service->snapshot($business,$id);
            $service->validateSubmission($business,$id);
            $workflow=$this->registry->workflowFor($business,$action,$snapshot);
            if (!$workflow) {
                $this->complete($service,$business,$action,$id,$actor->id,'Approved');
                return;
            }
            $workflow=DB::table('approval_workflows')->where('business_id',$business->id)->where('id',$workflow->id)->lockForUpdate()->first();
            if (!$workflow || !$workflow->is_enabled) $this->fail('Approval workflow changed. Submit again.');
            $steps=DB::table('approval_workflow_steps')->where('business_id',$business->id)->where('workflow_id',$workflow->id)->orderBy('step_order')->get();
            $ids=$steps->pluck('approver_user_id')->map(fn($x)=>(int)$x)->all();
            if (!$ids || in_array(0,$ids,true) || in_array((int)$actor->id,$ids,true) || BusinessUser::where('business_id',$business->id)->where('is_active',true)->where('approval_status','Approved')->whereIn('id',array_unique($ids))->count()!==count(array_unique($ids))) $this->fail('Workflow must have active named approvers; requester cannot approve own document.');
            foreach (BusinessUser::where('business_id',$business->id)->whereIn('id',array_unique($ids))->get() as $approver) {$this->reviewAccess($business,$approver);app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->assertSubject($business,$approver,$action,$id);}
            $service->markSubmitted($business,$id);
            $history=app(ApprovalHistory::class);
            $version=$history->version((int)$business->id,(int)$workflow->id,null);
            $entry=ApprovalRequest::create(['workflow_version_id'=>$version,'sla_hours'=>(int)$workflow->sla_hours,'business_id'=>$business->id,'workflow_id'=>$workflow->id,'subject_table'=>$def['table'],'subject_id'=>(string)$id,'requested_by'=>$actor->id,'submission_permission'=>$permission,'approval_status'=>'Pending','current_step'=>1,'action_key'=>$action,'document_snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'step_snapshot'=>json_encode($ids,JSON_THROW_ON_ERROR),'execution_status'=>'not_started']);
            $history->assign($entry,$ids[0]);
        });
    }
    private function complete(object $service,Business $business,string $action,int $id,int $actor,string $decision): array
    {
        $dates=$decision==='Approved'?app(\App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BranchDayPostingGuard::class)->forAction($business,$action,$id):[];
        $this->grant=[(int)$business->id,$action,$id,$actor,$decision];
        try { $service->completeApproval($business,$id,$actor,$decision,$this); }
        finally { $this->grant=null; }
        return $dates;
    }
    public function assertGrant(Business $business,string $action,int $id,int $actor,string $decision): void
    {
        if (DB::transactionLevel()<1 || $this->grant!==[(int)$business->id,$action,$id,$actor,$decision]) abort(403,'No approved action execution grant.');
    }
    public function reviewAccess(Business $business,BusinessUser $actor): void
    {
        $tree=app(BusinessNavigation::class)->forBusiness($business,$actor);$module=$tree->firstWhere('slug','approval');$menu=$module?->menus->firstWhere('slug','pending-approvals');
        abort_unless($menu,403);
        if (!$actor->isOwnerOf($business)) abort_unless($actor->accesses()->where('module_id',$module->id)->where('menu_id',$menu->id)->whereNull('child_menu_id')->where('is_active',true)->where('approval_status','Approved')->where('can_view',true)->where('can_update',true)->exists(),403);
    }
    public function steps(ApprovalRequest $entry): array { return json_decode((string)$entry->step_snapshot,true,512,JSON_THROW_ON_ERROR); }
    public function reassign(Business $business,BusinessUser $actor,int $requestId,int $to,string $reason,int $expectedStep,int $expectedAssignee): void
    {
        $this->ready();
        DB::transaction(function()use($business,$actor,$requestId,$to,$reason,$expectedStep,$expectedAssignee){
            $this->lockBusiness($business);$actor=$this->actor($business,$actor);abort_unless($actor->isOwnerOf($business),403);$this->reviewAccess($business,$actor);
            $r=ApprovalRequest::where('business_id',$business->id)->lockForUpdate()->findOrFail($requestId);
            if(!$r->action_key||$r->approval_status!=='Pending'||(int)$r->current_step!==$expectedStep||(int)$r->current_assignee_id!==$expectedAssignee)$this->fail('Approval task changed. Reload before reassigning.');
            if($to===(int)$r->requested_by||$to===(int)$actor->id||$to===$expectedAssignee||trim($reason)===''||mb_strlen($reason)>2000)$this->fail('Choose another user (not the requester) and provide a reason.');
            $person=BusinessUser::where('business_id',$business->id)->findOrFail($to);$person=$this->actor($business,$person);$this->reviewAccess($business,$person);app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->assertSubject($business,$person,$r->action_key,(int)$r->subject_id);
            $id=DB::table('approval_task_reassignments')->insertGetId(['business_id'=>$business->id,'approval_request_id'=>$r->id,'step_order'=>$r->current_step,'from_user_id'=>$expectedAssignee,'to_user_id'=>$to,'assigned_by'=>$actor->id,'reason'=>$reason,'created_at'=>now(),'updated_at'=>now()]);
            $history=app(ApprovalHistory::class);$history->assign($r,$to,'reassign-'.$id);$history->event($r,$expectedAssignee,'reassigned','reassign-'.$id);$history->event($r,(int)$r->requested_by,'reassigned','reassign-'.$id);
        });
    }
    public function decide(Business $business,BusinessUser $actor,int $requestId,string $decision,?string $comment,int $expectedStep): void
    {
        $this->ready();
        DB::transaction(function()use($business,$actor,$requestId,$decision,$comment,$expectedStep){
            $this->lockBusiness($business);$actor=$this->actor($business,$actor);
            $this->reviewAccess($business,$actor);
            $entry=ApprovalRequest::where('business_id',$business->id)->lockForUpdate()->findOrFail($requestId);
            if (!$entry->action_key || $entry->approval_status!=='Pending') $this->fail('Request already processed or not a document approval.');
            $def=$this->registry->definition($entry->action_key);$service=$this->registry->service($entry->action_key);
            app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->assertSubject($business,$actor,$entry->action_key,(int)$entry->subject_id);
            if ($decision==='Approved'){
                $requester=$this->actor($business,BusinessUser::where('business_id',$business->id)->findOrFail($entry->requested_by));
                app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->assertSubject($business,$requester,$entry->action_key,(int)$entry->subject_id);
                // NULL denotes a request submitted before this migration: do not invent its original CRUD permission.
                if($entry->submission_permission!==null)$this->authorize($business,$requester,$entry->action_key,$entry->submission_permission);
            }
            if ($entry->subject_table!==$def['table']) $this->fail('Approval document type mismatch.');
            if ((int)$entry->current_step!==$expectedStep) $this->fail('Approval step changed. Reload before reviewing.');
            $ids=$this->steps($entry);$index=(int)$entry->current_step-1;
            if ($decision==='Cancelled') abort_unless($actor->isOwnerOf($business)||(int)$entry->requested_by===(int)$actor->id,403);
            else abort_unless(in_array($decision,['Approved','Rejected'],true) && isset($ids[$index]) && (int)$entry->current_assignee_id===(int)$actor->id && (int)$entry->requested_by!==(int)$actor->id,403);
            if ($decision==='Approved' && json_decode((string)$entry->document_snapshot,true,512,JSON_THROW_ON_ERROR)!==$service->snapshot($business,(int)$entry->subject_id)) $this->fail('Document changed after submission. Cancel and create a new request.');
            $entry->decisions()->create(['business_id'=>$business->id,'actor_id'=>$actor->id,'step_order'=>$entry->current_step,'decision'=>$decision,'comment'=>$comment]);
            if ($decision==='Approved' && $index<count($ids)-1) { $entry->increment('current_step');app(ApprovalHistory::class)->assign($entry,(int)$ids[$index+1]);return; }
            // On failure, both final decision and all stock/ledger changes roll back together.
            $dates=$this->complete($service,$business,$entry->action_key,(int)$entry->subject_id,$actor->id,$decision);
            $entry->update(['approval_status'=>$decision,'decided_by'=>$actor->id,'decided_at'=>now(),'execution_status'=>$decision==='Approved'?'completed':'not_applicable','executed_at'=>$decision==='Approved'?now():null,'current_assignee_id'=>null,'step_due_at'=>null,'execution_branch_dates'=>$dates?json_encode((object)$dates,JSON_THROW_ON_ERROR):null]);
            app(ApprovalHistory::class)->event($entry,(int)$entry->requested_by,strtolower($decision));
        });
    }
}

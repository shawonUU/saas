<?php
namespace App\Http\Controllers\Public\Business\Admin\Approval\PendingApprovals;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalApproverPolicy;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Models\BusinessUser;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalRegistry;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\DeferredApprovalExecutor;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PendingApprovalController extends Controller
{
    public function index(Request $request, string $business, Access $access, ApprovalApproverPolicy $policy)
    {
        $ctx = $access->check($request, 'approval', 'pending-approvals');
        $business = $ctx['business'];
        $actor = $ctx['user'];
        $canReview = $access->permissions($ctx, 'approval', 'pending-approvals')['update'];
        $isOwner=$actor->isOwnerOf($business);$actorId=(int)$actor->id;
        $isAdmin=in_array(strtolower((string)($actor->role?->name??'')),['owner','admin'],true);
        $valid=$request->validate(['approval_status'=>['nullable','in:All,Pending,Approved,Rejected,Cancelled'],'subject_table'=>['nullable','string','max:100'],'tab'=>['nullable','in:inbox,mine,history,all']]);
        $tab=$valid['tab']??($isOwner?'all':'inbox');
        if($tab==='all'&&!$isOwner)abort(403);
        $query=ApprovalRequest::with(['workflow.steps.approverUser','decisions'])->where('business_id',$business->id);
        app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->scopeApprovals($query,$business,$actor);
        $status=$valid['approval_status']??($tab==='history'?'All':'Pending');
        if($tab==='inbox'){
            $query->where('approval_status','Pending')->where(function($q)use($actor,$actorId,$isOwner,$isAdmin){
                $q->where(function($x)use($actorId){$x->whereNotNull('action_key')->where('current_assignee_id',$actorId);})->orWhere(function($x)use($actor,$actorId,$isOwner,$isAdmin){$x->whereNull('action_key')->whereExists(function($z)use($actor,$actorId,$isOwner,$isAdmin){$z->selectRaw('1')->from('approval_workflow_steps as s')->whereColumn('s.business_id','approval_requests.business_id')->whereColumn('s.workflow_id','approval_requests.workflow_id')->whereColumn('s.step_order','approval_requests.current_step')->where(function($t)use($actor,$actorId,$isOwner,$isAdmin){$t->where('s.approver_user_id',$actorId)->orWhere(function($u)use($actor,$isOwner,$isAdmin){$u->whereNull('s.approver_user_id')->where(function($v)use($actor,$isOwner,$isAdmin){$v->where(function($w)use($actor){$w->whereNotNull('s.approver_role_id')->where('s.approver_role_id',$actor->role_id);});if($isOwner||$isAdmin)$v->orWhereNull('s.approver_role_id');});});});});});
            });
        }elseif($tab==='mine')$query->where('requested_by',$actorId);
        elseif($tab==='history'){
            $query->where('approval_status','<>','Pending');
            if(!$isOwner)$query->where(function($q)use($actorId){$q->where('requested_by',$actorId)->orWhere('decided_by',$actorId)->orWhereExists(fn($s)=>$s->selectRaw('1')->from('approval_decisions as d')->whereColumn('d.business_id','approval_requests.business_id')->whereColumn('d.approval_request_id','approval_requests.id')->where('d.actor_id',$actorId));});
        }
        if($tab!=='inbox'&&$status!=='All')$query->where('approval_status',$status);
        if(!empty($valid['subject_table']))$query->where('subject_table',$valid['subject_table']);
        $records=$query->orderByDesc('id')->paginate(20)->withQueryString();
        $deferredActions = Schema::hasTable('approval_deferred_actions')
            ? DB::table('approval_deferred_actions')->where('business_id', $business->id)
                ->whereIn('approval_request_id', $records->pluck('id')->all())->get()->keyBy('approval_request_id')
            : collect();
        $actions = []; $snapshots=[];
        foreach ($records as $entry) {
            if ($entry->action_key) {
                $ids=app(ApprovalEngine::class)->steps($entry);
                $assigned=$entry->current_assignee_id;
                $open=$entry->approval_status==='Pending';
                $canSee=true; // SQL visibility filter already limits this page to owner, requester, assignee or decision participant.
                if ($canSee) $snapshots[$entry->id]=json_decode($entry->document_snapshot,true,512,JSON_THROW_ON_ERROR);
                $actions[$entry->id]=['review'=>$open && $canReview && (int)$assigned===(int)$actor->id && (int)$entry->requested_by!==(int)$actor->id,
                    'cancel'=>$open && $canReview && ($isOwner || (int)$entry->requested_by===(int)$actor->id),
                    'approver'=>BusinessUser::where('business_id',$business->id)->whereKey($assigned)->value('name')??'—',
                    'step_count'=>count($ids),'reassign'=>$open && $isOwner && $canReview && $assigned!==null];
                continue;
            }
            $step = $entry->workflow?->steps?->firstWhere('step_order', $entry->current_step);
            $open = $entry->approval_status === 'Pending';
            $actions[$entry->id] = [
                'review' => $open && $canReview && $step && $policy->canReview($step, $actor, $isOwner, $isAdmin)
                    && (int)$entry->requested_by !== (int)$actor->id,
                'cancel' => $open && $canReview && ($isOwner || (int)$entry->requested_by === (int)$actor->id),
                'approver' => $step?->approverUser?->name ?? ($step && $step->approver_user_id === null
                    ? t('Legacy approval step', 'আগের পদ্ধতির অনুমোদন ধাপ') : t('Unassigned', 'অনির্ধারিত')),
            ];
        }
        $visible=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->scopeApprovals(ApprovalRequest::where('business_id',$business->id),$business,$actor)->select('id');
        $events=DB::table('approval_events')->where('business_id',$business->id)->where('recipient_id',$actorId)->whereIn('approval_request_id',$visible);
        $notifications=(clone $events)->orderByDesc('id')->limit(20)->get();$unread=(clone $events)->whereNull('read_at')->count();
        $reassignments=DB::table('approval_task_reassignments')->where('business_id',$business->id)->whereIn('approval_request_id',$records->pluck('id'))->orderBy('id')->get()->groupBy('approval_request_id');
        $versions=DB::table('approval_workflow_versions')->where('business_id',$business->id)->whereIn('id',$records->pluck('workflow_version_id')->filter())->get()->keyBy('id');
        $users=$isOwner?BusinessUser::where('business_id',$business->id)->where('is_active',true)->where('approval_status','Approved')->orderBy('name')->get(['id','name']):collect();
        return view('public.business.admin.approval.pending-approvals.index', compact('records','business','canReview','actions','deferredActions','snapshots','tab','status','isOwner','notifications','unread','reassignments','versions','users'));
    }
    public function readNotifications(Request $request,string $business,Access $access)
    {
        $ctx=$access->check($request,'approval','pending-approvals');
        DB::table('approval_events')->where('business_id',$ctx['business']->id)->where('recipient_id',$ctx['user']->id)->whereNull('read_at')->update(['read_at'=>now(),'updated_at'=>now()]);
        return back();
    }
    public function reassign(Request $request,string $business,int $record,Access $access,ApprovalEngine $engine)
    {
        $ctx=$access->check($request,'approval','pending-approvals',null,'update');
        $v=$request->validate(['to_user_id'=>'required|integer|min:1','reason'=>'required|string|max:2000','expected_step'=>'required|integer|min:1','expected_assignee'=>'required|integer|min:1']);
        $engine->reassign($ctx['business'],$ctx['user'],$record,(int)$v['to_user_id'],$v['reason'],(int)$v['expected_step'],(int)$v['expected_assignee']);
        return back()->with('success',t('Approval task reassigned.','অনুমোদনের দায়িত্ব পরিবর্তন হয়েছে।'));
    }

    public function decision(Request $request, string $business, int $record, Access $access,
                             ApprovalRegistry $registry, ApprovalApproverPolicy $policy)
    {
        $ctx = $access->check($request, 'approval', 'pending-approvals', null, 'update');
        $actor = $ctx['user'];
        $values = $request->validate(['decision'=>['required','in:Approved,Rejected,Cancelled'],
            'comment'=>['nullable','string','max:2000'],'expected_step'=>['nullable','integer','min:1']]);
        $document=ApprovalRequest::where('business_id',$ctx['business']->id)->findOrFail($record);
        app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->assertSubject($ctx['business'],$actor,$document->action_key,(int)$document->subject_id);
        if ($document->action_key) {
            app(ApprovalEngine::class)->decide($ctx['business'],$actor,$record,$values['decision'],$values['comment']??null,(int)($values['expected_step']??0));
            return back()->with('success',t('Approval decision saved.', 'অনুমোদনের সিদ্ধান্ত সংরক্ষিত।'));
        }
        DB::transaction(function () use ($ctx, $actor, $record, $registry, $policy, $values) {
            $entry = ApprovalRequest::with('workflow.steps')->where('business_id', $ctx['business']->id)
                ->lockForUpdate()->findOrFail($record);
            if(isset($values['expected_step'])&&(int)$values['expected_step']!==(int)$entry->current_step)throw ValidationException::withMessages(['decision'=>'Approval step changed. Reload.']);
            if ($entry->approval_status !== 'Pending') {
                throw ValidationException::withMessages(['decision'=>t('Already processed.', 'এই আবেদন আগেই নিষ্পত্তি হয়েছে।')]);
            }
            if ($entry->subject_table !== 'approval_deferred_actions' && !in_array($entry->subject_table, $registry->tables(), true)) abort(403);
            $workflow = $entry->workflow;
            abort_unless($workflow && (int)$workflow->business_id === (int)$ctx['business']->id, 403);
            $step = $workflow->steps->firstWhere('step_order', $entry->current_step);
            $owner = $actor->isOwnerOf($ctx['business']);
            $admin = in_array(strtolower((string)($actor->role?->name ?? '')), ['owner','admin'], true);
            if ($values['decision'] === 'Cancelled') {
                // Cancellation can be requested by the creator or tenant owner; not by any random approver.
                abort_unless($owner || (int)$entry->requested_by === (int)$actor->id, 403);
            } else {
                if (!$step) throw ValidationException::withMessages(['decision'=>t('Missing approver step.', 'অনুমোদনের ধাপ পাওয়া যায়নি।')]);
                abort_unless($policy->canReview($step, $actor, $owner, $admin), 403);
                if ((int)$entry->requested_by === (int)$actor->id) {
                    throw ValidationException::withMessages(['decision'=>t('You cannot review your own request.', 'নিজের আবেদন নিজে অনুমোদন বা প্রত্যাখ্যান করা যাবে না।')]);
                }
            }
            if ($entry->subject_table === 'approval_deferred_actions') {
                $entry->decisions()->create(['business_id'=>$ctx['business']->id, 'actor_id'=>$actor->id,
                    'step_order'=>$entry->current_step, 'decision'=>$values['decision'], 'comment'=>$values['comment']??null]);
                $last = (int)$workflow->steps->max('step_order');
                if ($values['decision'] === 'Approved' && (int)$entry->current_step < $last) {
                    $entry->current_step = (int)$entry->current_step + 1;
                    $entry->save();
                    return;
                }
                $executor = app(DeferredApprovalExecutor::class);
                if ($values['decision'] === 'Approved') $executor->execute($entry, $ctx['business']);
                else $executor->markRejected($entry, $ctx['business'], $values['decision']);
                $entry->approval_status = $values['decision'];
                $entry->decided_by = $actor->id;
                $entry->decided_at = now();
                $entry->save();
                return;
            }
            $table = $entry->subject_table;
            $row = DB::table($table)->where('business_id', $ctx['business']->id)
                ->where('id', $entry->subject_id)->lockForUpdate()->first();
            if (!$row || $row->approval_status !== 'Pending') {
                throw ValidationException::withMessages(['decision'=>t('Source record is not pending.', 'মূল রেকর্ড পেন্ডিং নেই।')]);
            }
            $entry->decisions()->create(['business_id'=>$ctx['business']->id, 'actor_id'=>$actor->id,
                'step_order'=>$entry->current_step, 'decision'=>$values['decision'], 'comment'=>$values['comment']??null]);
            $last = (int)$workflow->steps->max('step_order');
            if ($values['decision'] === 'Approved' && (int)$entry->current_step < $last) {
                $entry->current_step = (int)$entry->current_step + 1;
                $entry->save();
                return;
            }
            $status = $values['decision'];
            $data = ['approval_status'=>$status];
            if ($status === 'Approved') {
                if (Schema::hasColumn($table, 'is_active') && $entry->desired_active !== null) $data['is_active'] = (bool)$entry->desired_active;
                if (Schema::hasColumn($table, 'approved_at')) $data['approved_at'] = now();
                if (Schema::hasColumn($table, 'approved_by')) $data['approved_by'] = $actor->id;
            }
            DB::statement('SET @saas_approval_finalize=1');
            try {
                $changed = DB::table($table)->where('business_id', $ctx['business']->id)->where('id', $entry->subject_id)
                    ->where('approval_status', 'Pending')->update($data);
            } finally { DB::statement('SET @saas_approval_finalize=NULL'); }
            if ($changed !== 1) throw ValidationException::withMessages(['decision'=>t('Concurrent change; retry.', 'একসঙ্গে পরিবর্তন হয়েছে; আবার চেষ্টা করুন।')]);
            $entry->approval_status = $status;
            $entry->decided_by = $actor->id;
            $entry->decided_at = now();
            $entry->save();
        });
        return back()->with('success', t('Approval decision saved.', 'অনুমোদনের সিদ্ধান্ত সংরক্ষিত।'));
    }
}

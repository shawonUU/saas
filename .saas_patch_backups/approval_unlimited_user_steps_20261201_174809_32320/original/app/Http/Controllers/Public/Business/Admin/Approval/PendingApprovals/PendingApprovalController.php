<?php
namespace App\Http\Controllers\Public\Business\Admin\Approval\PendingApprovals;
use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalRegistry;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PendingApprovalController extends Controller
{
    public function index(Request $request,string $business,Access $access)
    {
        $ctx=$access->check($request,'approval','pending-approvals');$business=$ctx['business'];
        $canReview=$access->permissions($ctx,'approval','pending-approvals')['update'];
        $valid=$request->validate(['approval_status'=>['nullable','in:Pending,Approved,Rejected,Cancelled'],
            'subject_table'=>['nullable','string','max:100']]);
        $query=ApprovalRequest::with('workflow.steps','decisions')->where('business_id',$business->id);
        if(!empty($valid['approval_status']))$query->where('approval_status',$valid['approval_status']);
        else $query->where('approval_status','Pending');
        if(!empty($valid['subject_table']))$query->where('subject_table',$valid['subject_table']);
        $records=$query->orderByDesc('id')->paginate(20)->withQueryString();
        return view('public.business.admin.approval.pending-approvals.index',compact('records','business','canReview'));
    }

    public function decision(Request $request,string $business,int $record,Access $access,ApprovalRegistry $registry)
    {
        $ctx=$access->check($request,'approval','pending-approvals',null,'update');$actor=$ctx['user'];
        $values=$request->validate(['decision'=>['required','in:Approved,Rejected,Cancelled'],
            'comment'=>['nullable','string','max:2000']]);
        DB::transaction(function()use($ctx,$actor,$record,$registry,$values){
            $entry=ApprovalRequest::with('workflow.steps')->where('business_id',$ctx['business']->id)
                ->lockForUpdate()->findOrFail($record);
            if($entry->approval_status!=='Pending')throw ValidationException::withMessages(['decision'=>t('Already processed.','এই আবেদন আগেই নিষ্পত্তি হয়েছে।')]);
            if(!in_array($entry->subject_table,$registry->tables(),true))abort(403);
            $workflow=$entry->workflow;
            abort_unless($workflow && (int)$workflow->business_id===(int)$ctx['business']->id,403);
            $owner=$actor->isOwnerOf($ctx['business']);
            $admin=in_array(strtolower((string)($actor->role?->name??'')),['owner','admin'],true);
            $step=$workflow->steps->firstWhere('step_order',$entry->current_step);
            if(!$step)throw ValidationException::withMessages(['decision'=>t('Missing workflow approver step.','অনুমোদনের ধাপ নেই।')]);
            $canReview=$owner||($admin && !$step->approver_role_id) || ($step->approver_role_id && (int)$actor->role_id===(int)$step->approver_role_id);
            abort_unless($canReview,403);
            if($values['decision']!=='Cancelled' && (int)$entry->requested_by===(int)$actor->id)throw ValidationException::withMessages(['decision'=>t('You cannot approve or reject your own request.','নিজের আবেদন নিজে অনুমোদন বা বাতিল করতে পারবেন না।')]);
            if($values['decision']==='Cancelled' && !$owner && (int)$entry->requested_by!==(int)$actor->id)abort(403);
            $table=$entry->subject_table;
            // Both predicates prevent a forged request from changing another tenant's row.
            $row=DB::table($table)->where('business_id',$ctx['business']->id)->where('id',$entry->subject_id)
                ->lockForUpdate()->first();
            if(!$row || $row->approval_status!=='Pending')throw ValidationException::withMessages(['decision'=>t('Source record is not pending.','মূল রেকর্ড পেন্ডিং নেই।')]);
            $entry->decisions()->create(['business_id'=>$ctx['business']->id,'actor_id'=>$actor->id,
                'step_order'=>$entry->current_step,'decision'=>$values['decision'],'comment'=>$values['comment']??null]);
            $last=(int)$workflow->steps->max('step_order');
            if($values['decision']==='Approved' && $entry->current_step<$last) {
                $entry->current_step++;$entry->save();return;
            }
            $status=$values['decision'];$data=['approval_status'=>$status];
            if($status==='Approved') {
                if(Schema::hasColumn($table,'is_active') && $entry->desired_active!==null)$data['is_active']=(bool)$entry->desired_active;
                if(Schema::hasColumn($table,'approved_at'))$data['approved_at']=now();
                if(Schema::hasColumn($table,'approved_by'))$data['approved_by']=$actor->id;
            }
            // Conditional update rejects racing revisions and does not run financial/stock posting.
            // The database trigger permits a status transition only inside a reviewed decision.
            DB::statement('SET @saas_approval_finalize=1');
            try {
                $changed=DB::table($table)->where('business_id',$ctx['business']->id)->where('id',$entry->subject_id)
                    ->where('approval_status','Pending')->update($data);
            } finally { DB::statement('SET @saas_approval_finalize=NULL'); }
            if($changed!==1)throw ValidationException::withMessages(['decision'=>t('Concurrent change; retry.','একসঙ্গে পরিবর্তন হয়েছে; আবার চেষ্টা করুন।')]);
            $entry->approval_status=$status;$entry->decided_by=$actor->id;$entry->decided_at=now();$entry->save();
        });
        return back()->with('success',t('Approval decision saved.','অনুমোদনের সিদ্ধান্ত সংরক্ষিত।'));
    }
}

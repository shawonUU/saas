<?php
namespace App\Http\Controllers\Public\Business\Admin\Approval\PendingApprovals;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalApproverPolicy;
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
        $valid = $request->validate(['approval_status'=>['nullable','in:Pending,Approved,Rejected,Cancelled'],
            'subject_table'=>['nullable','string','max:100']]);
        $query = ApprovalRequest::with(['workflow.steps.approverUser', 'decisions'])->where('business_id', $business->id);
        $query->where('approval_status', !empty($valid['approval_status']) ? $valid['approval_status'] : 'Pending');
        if (!empty($valid['subject_table'])) $query->where('subject_table', $valid['subject_table']);
        $records = $query->orderByDesc('id')->paginate(20)->withQueryString();
        $deferredActions = Schema::hasTable('approval_deferred_actions')
            ? DB::table('approval_deferred_actions')->where('business_id', $business->id)
                ->whereIn('approval_request_id', $records->pluck('id')->all())->get()->keyBy('approval_request_id')
            : collect();
        $isOwner = $actor->isOwnerOf($business);
        $isAdmin = in_array(strtolower((string)($actor->role?->name ?? '')), ['owner','admin'], true);
        $actions = [];
        foreach ($records as $entry) {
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
        return view('public.business.admin.approval.pending-approvals.index', compact('records', 'business', 'canReview', 'actions', 'deferredActions'));
    }

    public function decision(Request $request, string $business, int $record, Access $access,
                             ApprovalRegistry $registry, ApprovalApproverPolicy $policy)
    {
        $ctx = $access->check($request, 'approval', 'pending-approvals', null, 'update');
        $actor = $ctx['user'];
        $values = $request->validate(['decision'=>['required','in:Approved,Rejected,Cancelled'],
            'comment'=>['nullable','string','max:2000']]);
        DB::transaction(function () use ($ctx, $actor, $record, $registry, $policy, $values) {
            $entry = ApprovalRequest::with('workflow.steps')->where('business_id', $ctx['business']->id)
                ->lockForUpdate()->findOrFail($record);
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

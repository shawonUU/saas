<?php
namespace App\Services\Public\Business\Admin\Approval\Core;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Local in-app events; no external delivery or automatic financial execution. */
final class ApprovalHistory
{
    public function version(int $businessId,int $workflowId,?int $actorId): int
    {
        $w=DB::table('approval_workflows')->where('business_id',$businessId)->where('id',$workflowId)->first();
        if(!$w)throw new \RuntimeException('Workflow not found.');
        $steps=DB::table('approval_workflow_steps')->where('business_id',$businessId)->where('workflow_id',$workflowId)->orderBy('step_order')->get()->map(fn($s)=>['user_id'=>$s->approver_user_id,'role_id'=>$s->approver_role_id])->all();
        $key=['business_id'=>$businessId,'workflow_id'=>$workflowId,'version_no'=>$w->version_no];
        DB::table('approval_workflow_versions')->insertOrIgnore($key+['snapshot'=>json_encode(['workflow'=>(array)$w,'steps'=>$steps],JSON_THROW_ON_ERROR),'created_by'=>$actorId,'created_at'=>now(),'updated_at'=>now()]);
        return (int)DB::table('approval_workflow_versions')->where($key)->value('id');
    }
    public function event(ApprovalRequest $r,int $recipient,string $type,string $suffix=''): void
    {
        if($recipient<1||!BusinessUser::where('business_id',$r->business_id)->whereKey($recipient)->exists())return;
        $row=['business_id'=>$r->business_id,'approval_request_id'=>$r->id,'recipient_id'=>$recipient,'event_type'=>$type,'event_key'=>hash('sha256',implode(':',[$r->id,$r->current_step,$recipient,$type,$suffix])),'step_order'=>$r->current_step,'created_at'=>now(),'updated_at'=>now()];
        if(Schema::hasColumn('approval_events','notification_delivery_requested'))$row['notification_delivery_requested']=true;
        DB::table('approval_events')->insertOrIgnore($row);
    }
    public function assign(ApprovalRequest $r,int $assignee,string $suffix=''): void
    {
        $r->update(['current_assignee_id'=>$assignee,'step_due_at'=>$r->sla_hours?now()->addHours((int)$r->sla_hours):null]);
        $this->event($r,$assignee,'assigned',$suffix);
    }
    public function owners(Business $business): iterable
    {
        return BusinessUser::with('role')->where('business_id',$business->id)->where('user_id',$business->owner_id)->where('is_active',true)->where('approval_status','Approved')->get()->filter(fn($u)=>$u->isOwnerOf($business));
    }
}

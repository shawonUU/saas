<?php
namespace App\Console\Commands;

use App\Models\Business;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalHistory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NotifyOverdueApprovals extends Command
{
    protected $signature='approval:notify-overdue';
    protected $description='Create deduplicated in-app reminders and owner escalation notices for overdue document approvals';
    public function handle(ApprovalHistory $history): int
    {
        if(!Schema::hasTable('approval_events')){$this->error('Run Phase 6 migration first.');return self::FAILURE;}
        $count=0;
        ApprovalRequest::where('approval_status','Pending')->whereNotNull('action_key')->whereNotNull('current_assignee_id')->where('step_due_at','<=',now())->chunkById(100,function($requests)use($history,&$count){
            foreach($requests as $candidate)DB::transaction(function()use($history,$candidate,&$count){
                $b=Business::whereKey($candidate->business_id)->lockForUpdate()->first();if(!$b)return;
                $r=ApprovalRequest::where('business_id',$b->id)->lockForUpdate()->find($candidate->id);
                if(!$r||$r->approval_status!=='Pending'||!$r->action_key||!$r->step_due_at||!$r->current_assignee_id||now()->lt($r->step_due_at))return;
                $assignment=DB::table('approval_task_reassignments')->where('business_id',$b->id)->where('approval_request_id',$r->id)->where('step_order',$r->current_step)->max('id')??0;
                $suffix='task-'.$assignment;
                $history->event($r,(int)$r->current_assignee_id,'overdue',$suffix);
                foreach($history->owners($b) as $owner)$history->event($r,(int)$owner->id,'escalated',$suffix);
                $count++;
            });
        });
        $this->info('Overdue tasks checked: '.$count.'. Notices are deduplicated per task assignment. No approval or posting was performed.');return self::SUCCESS;
    }
}

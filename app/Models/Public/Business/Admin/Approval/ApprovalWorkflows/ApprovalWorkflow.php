<?php
namespace App\Models\Public\Business\Admin\Approval\ApprovalWorkflows;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use Illuminate\Database\Eloquent\Model;

class ApprovalWorkflow extends Model
{
    protected $table = 'approval_workflows';
    protected $guarded = [];
    protected $casts = ['is_enabled' => 'boolean'];
    public function steps() { return $this->hasMany(ApprovalWorkflowStep::class, 'workflow_id')->orderBy('step_order'); }
    public function pendingRequests() { return $this->hasMany(ApprovalRequest::class, 'workflow_id')->where('approval_status', 'Pending'); }
}

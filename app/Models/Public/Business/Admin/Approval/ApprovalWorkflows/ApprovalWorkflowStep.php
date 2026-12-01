<?php
namespace App\Models\Public\Business\Admin\Approval\ApprovalWorkflows;
use App\Models\BusinessUser;
use Illuminate\Database\Eloquent\Model;

class ApprovalWorkflowStep extends Model
{
    protected $table = 'approval_workflow_steps';
    protected $guarded = [];
    public function approverUser()
    {
        return $this->belongsTo(BusinessUser::class, 'approver_user_id')->withTrashed();
    }
}

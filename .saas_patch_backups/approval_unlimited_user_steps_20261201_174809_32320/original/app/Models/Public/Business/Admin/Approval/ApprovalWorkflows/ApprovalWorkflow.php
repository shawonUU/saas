<?php
namespace App\Models\Public\Business\Admin\Approval\ApprovalWorkflows;
use Illuminate\Database\Eloquent\Model;
class ApprovalWorkflow extends Model
{
    protected $table = 'approval_workflows';
    protected $guarded = [];
    protected $casts = ['is_enabled'=>'boolean'];
    public function steps() { return $this->hasMany(ApprovalWorkflowStep::class,'workflow_id')->orderBy('step_order'); }
}

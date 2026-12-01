<?php
namespace App\Models\Public\Business\Admin\Approval\PendingApprovals;
use Illuminate\Database\Eloquent\Model;
class ApprovalRequest extends Model
{
    protected $table='approval_requests';
    protected $guarded=[];
    public function workflow() { return $this->belongsTo(\App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow::class,'workflow_id'); }
    public function decisions() { return $this->hasMany(ApprovalDecision::class,'approval_request_id')->orderBy('id'); }
}

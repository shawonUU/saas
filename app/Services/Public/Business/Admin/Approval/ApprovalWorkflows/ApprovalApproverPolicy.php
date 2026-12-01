<?php
namespace App\Services\Public\Business\Admin\Approval\ApprovalWorkflows;

use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflowStep;

/** One named business user must sign each new step; old role steps are read-only legacy. */
class ApprovalApproverPolicy
{
    public function canReview(ApprovalWorkflowStep $step, BusinessUser $actor, bool $isOwner, bool $isAdmin): bool
    {
        if ((int)$step->business_id !== (int)$actor->business_id
            || !(bool)$actor->is_active || $actor->approval_status !== 'Approved'
            || $actor->trashed()) return false;

        if ($step->approver_user_id !== null) {
            // The owner cannot bypass a step assigned to another person.
            return (int)$step->approver_user_id === (int)$actor->id;
        }

        // Transitional support ONLY for previously created pending role-based requests.
        // Migration disables all role-only workflows for future submissions.
        if ($step->approver_role_id !== null) {
            return (int)$step->approver_role_id === (int)$actor->role_id;
        }
        return $isOwner || $isAdmin;
    }
}

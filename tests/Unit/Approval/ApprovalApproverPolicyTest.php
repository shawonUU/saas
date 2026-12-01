<?php
namespace Tests\Unit\Approval;

use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflowStep;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalApproverPolicy;
use PHPUnit\Framework\TestCase;

class ApprovalApproverPolicyTest extends TestCase
{
    private function user(int $id, int $roleId = 2): BusinessUser
    {
        $user = new BusinessUser(['business_id'=>12, 'role_id'=>$roleId, 'is_active'=>1, 'approval_status'=>'Approved']);
        $user->id = $id;
        return $user;
    }

    public function test_only_named_user_may_approve_even_if_another_user_is_owner(): void
    {
        $policy = new ApprovalApproverPolicy();
        $step = new ApprovalWorkflowStep(['business_id'=>12, 'approver_user_id'=>41]);
        self::assertTrue($policy->canReview($step, $this->user(41), false, false));
        self::assertFalse($policy->canReview($step, $this->user(42), true, true));
    }

    public function test_wrong_tenant_and_inactive_approver_are_rejected(): void
    {
        $policy = new ApprovalApproverPolicy();
        $step = new ApprovalWorkflowStep(['business_id'=>12, 'approver_user_id'=>41]);
        $wrongTenant = $this->user(41);
        $wrongTenant->business_id = 13;
        self::assertFalse($policy->canReview($step, $wrongTenant, false, false));
        $disabled = $this->user(41);
        $disabled->is_active = false;
        self::assertFalse($policy->canReview($step, $disabled, false, false));
    }

    public function test_existing_legacy_role_steps_remain_reviewable_during_migration(): void
    {
        $policy = new ApprovalApproverPolicy();
        $step = new ApprovalWorkflowStep(['business_id'=>12, 'approver_user_id'=>null, 'approver_role_id'=>9]);
        self::assertTrue($policy->canReview($step, $this->user(51, 9), false, false));
        self::assertFalse($policy->canReview($step, $this->user(52, 3), false, false));
    }
}

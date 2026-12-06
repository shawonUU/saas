<?php
namespace Tests\Feature;

use Tests\TestCase;

final class AdminListUiTest extends TestCase
{
    public function test_recorded_approval_status_is_rendered_as_its_own_badge(): void
    {
        $html=view('portals.partials.approval-status',['approvalRecord'=>(object)['approval_status'=>'Pending','status'=>'posted','is_active'=>true]])->render();
        $this->assertStringContainsString('ui-approval-pending',$html);
        $this->assertStringNotContainsString('ui-approval-approved',$html);
    }

    public function test_unknown_approval_status_is_not_inferred_from_business_status(): void
    {
        $html=view('portals.partials.approval-status',['approvalRecord'=>(object)['status'=>'posted','is_active'=>true]])->render();
        $this->assertStringContainsString('ui-approval-neutral',$html);
        $this->assertStringContainsString('—',$html);
    }

    public function test_explicit_approval_status_uses_the_same_component(): void
    {
        foreach(['Approved'=>'approved','Rejected'=>'rejected','Cancelled'=>'cancelled'] as $value=>$tone){
            $html=view('portals.partials.approval-status',['approvalValue'=>$value])->render();
            $this->assertStringContainsString('ui-approval-'.$tone,$html);
        }
    }
}

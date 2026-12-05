<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,User};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalActionRegistry as Actions,ApprovalEngine,ApprovalPolicyResolver};
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,BranchMembershipService};
use App\Services\Public\Business\Admin\Hr\Employees\EmployeeList\EmployeeService;
use App\Services\Public\Business\Admin\Hr\Attendance\DailyAttendance\AttendanceService;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BranchEmployeeAttendanceTest extends TestCase
{
    use RefreshDatabase;
    private function tenant(string $key='hr-branch'): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $u=User::create(['name'=>'Owner','email'=>$key.'@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$u->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>$key,'domain'=>$key,'approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $r=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $owner=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$r->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $r=BusinessRole::create(['business_id'=>$b->id,'name'=>'HR','is_owner'=>false,'approval_status'=>'Approved']);
        $u=User::create(['name'=>'Reviewer','email'=>$key.'-review@test.local','approval_status'=>'Approved']);
        $reviewer=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$r->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $scope=DB::table('menus as n')->join('modules as m','m.id','=','n.module_id')->where('m.slug','approval')->where('n.slug','pending-approvals')->first(['m.id as module_id','n.id as menu_id']);
        BusinessUserAccess::create(['business_user_id'=>$reviewer->id,'module_id'=>$scope->module_id,'menu_id'=>$scope->menu_id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
        foreach([Actions::EMPLOYEE,Actions::ATTENDANCE] as $action)BusinessUserAccess::create(app(Actions::class)->scope($action)+['business_user_id'=>$reviewer->id,'can_view'=>true,'can_create'=>true,'can_update'=>true,'approval_status'=>'Approved']);
        $main=app(BranchAccess::class)->ensureDefault($b);request()->attributes->set('current_branch',$main);
        return [$b,$owner,$reviewer,$main];
    }
    private function outlet($b,$owner)
    {
        $doc=app(MasterDataApprovalService::class)->submit($b,$owner,'branch','create',['code'=>'OUTLET','name'=>'Outlet','name_bn'=>'আউটলেট','is_active'=>true]);
        return app(BranchAccess::class)->active($b)->findOrFail($doc->record_id);
    }
    private function employee($main,array $ids,?int $link=null): array
    {return ['code'=>'EMP-01','name'=>'Employee One','designation'=>'Cashier','primary_branch_id'=>$main->id,'branch_ids'=>$ids,'business_user_id'=>$link,'is_active'=>true];}
    private function workflow($b,$reviewer,string $action,$branch=null): void
    {
        $scope=app(Actions::class)->scope($action);$rules=$branch?app(ApprovalPolicyResolver::class)->normalize($b,$action,['branch_id'=>$branch->id]):[];
        $w=ApprovalWorkflow::create($scope+['business_id'=>$b->id,'scope_key'=>'action:'.Str::uuid(),'action_key'=>$action,'conditions'=>json_encode($rules),'priority'=>100,'name'=>'HR review','is_enabled'=>true]);
        $w->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
    }
    private function requestFor($b,string $action,int $id): ApprovalRequest
    {return ApprovalRequest::where('business_id',$b->id)->where('action_key',$action)->where('subject_id',(string)$id)->firstOrFail();}
    private function attendance($b,$branch,int $employee): array
    {return ['branch_id'=>$branch->id,'employee_id'=>$employee,'attendance_date'=>app(AttendanceService::class)->date($b,(int)$branch->id),'attendance_status'=>'Present'];}
    public function test_employee_assignment_does_not_grant_workspace_access(): void
    {
        [$b,$owner,$reviewer,$main]=$this->tenant();$outlet=$this->outlet($b,$owner);$service=app(EmployeeService::class);
        $doc=$service->submit($b,$owner,$this->employee($outlet,[$main->id,$outlet->id],$reviewer->id));
        $this->assertSame('Approved',$doc->approval_status);$this->assertSame([(int)$main->id,(int)$outlet->id],$service->branchIds($b,$doc->employee_id));
        $this->assertSame((int)$outlet->id,app(BranchAccess::class)->employeePreference($b,$reviewer));
        $this->assertFalse(app(BranchAccess::class)->allowed($b,$reviewer)->contains('id',$outlet->id));
        app(BranchMembershipService::class)->submit($b,$owner,$reviewer->id,[(int)$main->id,(int)$outlet->id],false);
        $this->assertTrue(app(BranchAccess::class)->allowed($b,$reviewer)->contains('id',$outlet->id));
    }
    public function test_employee_create_and_update_use_pending_revision_and_approval(): void
    {
        [$b,$owner,$reviewer,$main]=$this->tenant();$outlet=$this->outlet($b,$owner);app(BranchMembershipService::class)->submit($b,$owner,$reviewer->id,[],true);$this->workflow($b,$reviewer,Actions::EMPLOYEE);
        $s=app(EmployeeService::class);$data=$this->employee($main,[$main->id]);$doc=$s->submit($b,$owner,$data);$this->assertSame('Pending',$doc->approval_status);$this->assertFalse($s->assigned($b,$main->id)->exists());
        app(ApprovalEngine::class)->decide($b,$reviewer->fresh(),$this->requestFor($b,Actions::EMPLOYEE,$doc->id)->id,'Approved',null,1);
        $this->assertTrue($s->assigned($b,$main->id)->exists());$data['branch_ids']=[$main->id,$outlet->id];$data['designation']='Manager';
        $change=$s->submit($b,$owner,$data,$doc->employee_id,$s->version($b,$doc->employee_id));$this->assertSame('Pending',$change->approval_status);$this->assertFalse($s->assigned($b,$outlet->id)->exists());
        app(ApprovalEngine::class)->decide($b,$reviewer->fresh(),$this->requestFor($b,Actions::EMPLOYEE,$change->id)->id,'Rejected','Keep current assignment',1);
        $this->assertDatabaseHas('hr_employees',['id'=>$doc->employee_id,'designation'=>'Cashier','approval_status'=>'Approved']);
        $this->assertFalse($s->assigned($b,$outlet->id)->exists());
    }
    public function test_employee_admin_requires_business_wide_access_and_valid_primary_branch(): void
    {
        [$b,$owner,$reviewer,$main]=$this->tenant();$outlet=$this->outlet($b,$owner);$s=app(EmployeeService::class);
        try{$s->submit($b,$reviewer,$this->employee($main,[$main->id]));$this->fail('Branch-only user created employee.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        try{$s->submit($b,$owner,$this->employee($outlet,[$main->id]));$this->fail('Primary branch was not assigned.');}catch(ValidationException $e){$this->assertArrayHasKey('employee',$e->errors());}
        $this->assertDatabaseCount('hr_employees',0);
    }
    public function test_attendance_is_unique_across_branches(): void
    {
        [$b,$owner,,$main]=$this->tenant();$outlet=$this->outlet($b,$owner);$s=app(EmployeeService::class);$employee=$s->submit($b,$owner,$this->employee($main,[$main->id,$outlet->id]));
        $a=app(AttendanceService::class);$record=$a->submit($b,$owner,$this->attendance($b,$main,$employee->employee_id));$this->assertSame('Approved',$record->approval_status);
        request()->attributes->set('current_branch',$outlet);
        try{$a->submit($b,$owner,$this->attendance($b,$outlet,$employee->employee_id));$this->fail('Duplicate attendance.');}catch(ValidationException $e){$this->assertArrayHasKey('attendance',$e->errors());}
        $this->assertDatabaseCount('hr_attendances',1);$this->assertDatabaseCount('journals',0);$this->assertDatabaseCount('payments',0);$this->assertDatabaseCount('stock_movements',0);
    }
    public function test_pending_attendance_rejection_releases_daily_key_and_keeps_original_date(): void
    {
        [$b,$owner,$reviewer,$main]=$this->tenant();$employee=app(EmployeeService::class)->submit($b,$owner,$this->employee($main,[$main->id]));$this->workflow($b,$reviewer,Actions::ATTENDANCE,$main);
        $a=app(AttendanceService::class);$input=$this->attendance($b,$main,$employee->employee_id);$doc=$a->submit($b,$owner,$input);$this->assertSame('Pending',$doc->approval_status);
        app(ApprovalEngine::class)->decide($b,$reviewer,$this->requestFor($b,Actions::ATTENDANCE,$doc->id)->id,'Rejected','Incorrect',1);
        $this->assertDatabaseHas('hr_attendances',['id'=>$doc->id,'active_date'=>null,'approval_status'=>'Rejected']);
        $doc=$a->submit($b,$owner,$input);app(ApprovalEngine::class)->decide($b,$reviewer,$this->requestFor($b,Actions::ATTENDANCE,$doc->id)->id,'Approved',null,1);
        $this->assertDatabaseHas('hr_attendances',['id'=>$doc->id,'attendance_date'=>$input['attendance_date'],'approval_status'=>'Approved']);
    }
    public function test_unassigned_attendance_and_direct_completion_are_blocked(): void
    {
        [$b,$owner,$reviewer,$main]=$this->tenant();$outlet=$this->outlet($b,$owner);$employee=app(EmployeeService::class)->submit($b,$owner,$this->employee($main,[$main->id]));
        $a=app(AttendanceService::class);request()->attributes->set('current_branch',$outlet);
        try{$a->submit($b,$owner,$this->attendance($b,$outlet,$employee->employee_id));$this->fail('Unassigned employee attendance accepted.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        request()->attributes->set('current_branch',$main);$this->workflow($b,$reviewer,Actions::ATTENDANCE,$main);$doc=$a->submit($b,$owner,$this->attendance($b,$main,$employee->employee_id));
        try{$a->completeApproval($b,$doc->id,$owner->id,'Approved',app(ApprovalEngine::class));$this->fail('Missing grant accepted.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertDatabaseHas('hr_attendances',['id'=>$doc->id,'approval_status'=>'Pending']);
    }
    public function test_hr_pages_and_stale_branch_token(): void
    {
        [$b,$owner,,$main]=$this->tenant();$outlet=$this->outlet($b,$owner);$employee=app(EmployeeService::class)->submit($b,$owner,$this->employee($main,[$main->id]));
        $url='http://admin.'.$b->domain.'.'.config('saas.domain');$key=app(BranchAccess::class)->sessionKey($b,$owner);
        $this->actingAs($owner,'business_admin')->withSession([$key=>(int)$main->id])->get($url.'/hr/employees/employee-list')->assertOk()->assertSee('EMP-01');
        $this->get($url.'/hr/attendance/daily-attendance')->assertOk();
        $this->withSession([$key=>(int)$outlet->id])->postJson($url.'/hr/attendance/daily-attendance',$this->attendance($b,$main,$employee->employee_id)+['branch_context_id'=>$main->id])->assertUnprocessable()->assertJsonValidationErrors('branch_context_id');
    }
}

<?php
namespace App\Services\Public\Business\Admin\Hr\Attendance\DailyAttendance;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions};
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,DocumentLocation};
use App\Services\Public\Business\Admin\Hr\Employees\EmployeeList\EmployeeService;
use App\Services\Public\Business\Admin\Settings\Business\BusinessDate\{BranchDayService,BusinessDateService};
use Illuminate\Support\Facades\{DB,Schema,Validator};
use Illuminate\Validation\ValidationException;

/** One manual daily status per employee and operational date across the tenant. No payroll posting. */
final class AttendanceService
{
    public const STATUSES=['Present','Absent','Leave','Off'];
    public function __construct(private ApprovalEngine $engine,private EmployeeService $employees,private BranchAccess $branches,private DocumentLocation $location,private BranchDayService $branchDays,private BusinessDateService $days){}
    public function ready(): bool {return $this->employees->ready()&&Schema::hasTable('hr_attendances');}
    private function fail(string $message): never {throw ValidationException::withMessages(['attendance'=>$message]);}
    public function date(Business $b,int $branch): string
    {
        $state=$this->branchDays->setting($b,$branch);
        return $state?->manual_mode?$state->open_date->toDateString():$this->days->current($b)->open_date->toDateString();
    }
    private function openDate(Business $b,int $branch): string
    {
        $date=$this->branchDays->postingDate($b,$branch);
        if($date!==null)return $date;
        $state=$this->days->current($b);$state=$state->newQuery()->where('business_id',$b->id)->lockForUpdate()->firstOrFail();
        if($this->days->status($state)['overdue'])$this->fail('Close the overdue business day before recording attendance.');
        return $state->open_date->toDateString();
    }
    private function doc(Business $b,int $id): object {$r=DB::table('hr_attendances')->where('business_id',$b->id)->where('id',$id)->lockForUpdate()->first();abort_unless($r,404);return $r;}
    public function submit(Business $b,BusinessUser $actor,array $input): object
    {
        abort_unless($this->ready(),503,'Run HR branch migration first.');
        $v=Validator::make($input,['branch_id'=>'required|integer|min:1','employee_id'=>'required|integer|min:1','attendance_date'=>'required|date_format:Y-m-d','attendance_status'=>'required|in:Present,Absent,Leave,Off','notes'=>'nullable|string|max:500'])->validate();
        return DB::transaction(function()use($b,$actor,$v){
            $this->engine->lockBusiness($b);$actor=$this->engine->actor($b,$actor);$this->engine->authorize($b,$actor,Actions::ATTENDANCE,'create');
            $branch=$this->location->selectedBranch($b,$actor);abort_unless($branch===(int)$v['branch_id'],409,'Branch changed. Reload.');
            $date=$this->openDate($b,$branch);if($date!==$v['attendance_date'])$this->fail('Operational date changed. Reload.');
            $employee=$this->employees->assigned($b,$branch)->where('id',(int)$v['employee_id'])->lockForUpdate()->first();abort_unless($employee,403,'Employee is not active and assigned to this branch.');
            if(DB::table('hr_employee_requests')->where('business_id',$b->id)->where('pending_key',$employee->id)->exists())$this->fail('Resolve the pending employee change before recording attendance.');
            if(DB::table('hr_attendances')->where('business_id',$b->id)->where('employee_id',$employee->id)->where('active_date',$date)->exists())$this->fail('This employee already has a pending or approved attendance record for the date.');
            $id=DB::table('hr_attendances')->insertGetId(['business_id'=>$b->id,'employee_id'=>$employee->id,'branch_id'=>$branch,'attendance_date'=>$date,'active_date'=>$date,'employee_code'=>$employee->code,'employee_name'=>$employee->name,'attendance_status'=>$v['attendance_status'],'notes'=>$v['notes']??null,'requested_by'=>$actor->id,'approval_status'=>'Pending','created_at'=>now(),'updated_at'=>now()]);
            $this->engine->submit($b,$actor,Actions::ATTENDANCE,(int)$id,'create');return $this->doc($b,(int)$id);
        });
    }
    public function snapshot(Business $b,int $id): array
    {
        $d=$this->doc($b,$id);
        return ['number'=>$d->employee_code.' / '.$d->attendance_date,'branch_id'=>(int)$d->branch_id,'total'=>'0.00','items'=>[],'notes'=>'Daily attendance (no payroll posting)','master_data'=>['menu'=>'hr.attendance.daily-attendance','record_id'=>(int)$d->id,'operation'=>'create','before'=>[],'after'=>['employee_id'=>(int)$d->employee_id,'code'=>$d->employee_code,'name'=>$d->employee_name,'branch_id'=>(int)$d->branch_id,'attendance_date'=>$d->attendance_date,'status'=>$d->attendance_status,'notes'=>$d->notes]]];
    }
    public function validateSubmission(Business $b,int $id): void
    {
        $d=$this->doc($b,$id);
        if($d->approval_status!=='Pending'||$d->active_date!==$d->attendance_date||!in_array($d->attendance_status,self::STATUSES,true))$this->fail('Invalid or already processed attendance.');
        if(!$this->employees->assigned($b,(int)$d->branch_id)->where('id',$d->employee_id)->exists()||!$this->branches->active($b)->whereKey($d->branch_id)->exists())$this->fail('Employee or branch is no longer eligible.');
    }
    public function markSubmitted(Business $b,int $id): void {$this->validateSubmission($b,$id);}
    public function completeApproval(Business $b,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $engine->assertGrant($b,Actions::ATTENDANCE,$id,$actor,$decision);$d=$this->doc($b,$id);
        if($d->approval_status!=='Pending')$this->fail('Attendance already processed.');
        if($decision==='Approved'){
            $requester=BusinessUser::where('business_id',$b->id)->findOrFail($d->requested_by);$requester=$engine->actor($b,$requester);$engine->authorize($b,$requester,Actions::ATTENDANCE,'create');$this->branches->assertSubject($b,$requester,Actions::ATTENDANCE,$id);$this->validateSubmission($b,$id);
        }
        // Approving historical attendance does not reopen a day or create a financial transaction.
        if(DB::table('hr_attendances')->where('business_id',$b->id)->where('id',$id)->where('approval_status','Pending')->update(['approval_status'=>$decision,'active_date'=>$decision==='Approved'?$d->attendance_date:null,'approved_by'=>$decision==='Approved'?$actor:null,'approved_at'=>$decision==='Approved'?now():null,'updated_at'=>now()])!==1)$this->fail('Attendance already completed.');
    }
}

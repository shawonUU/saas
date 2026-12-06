<?php
namespace App\Http\Controllers\Public\Business\Admin\Hr\Attendance\DailyAttendance;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Hr\Attendance\DailyAttendance\Attendance;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Services\Public\Business\Admin\Hr\Employees\EmployeeList\EmployeeService;
use App\Services\Public\Business\Admin\Hr\Attendance\DailyAttendance\AttendanceService;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function index(Request $r,Access $a,DocumentLocation $location,AttendanceService $service,EmployeeService $employees)
    {
        $ctx=$a->check($r,'hr','attendance','daily-attendance');abort_unless($service->ready(),503,'Run HR branch migration.');$b=$ctx['business'];$branch=$location->selectedBranch($b,$ctx['user']);
        $current=$service->date($b,$branch);$v=$r->validate(['date'=>'nullable|date_format:Y-m-d']);$date=$v['date']??$current;
        $ctx+=['title'=>t('Daily Attendance','দৈনিক উপস্থিতি'),'branchId'=>$branch,'currentDate'=>$current,'date'=>$date,'permissions'=>$a->permissions($ctx,'hr','attendance','daily-attendance'),'employees'=>$employees->assigned($b,$branch)->orderBy('code')->get(['id','code','name']),'records'=>\App\Services\Public\Business\Admin\Shared\ListPage::page(Attendance::where('business_id',$b->id)->where('branch_id',$branch)->where('attendance_date',$date)->orderByDesc('id'),$r,['employee_code'=>'text','employee_name'=>'text','attendance_date'=>'date','attendance_status'=>'text','approval_status'=>'text','notes'=>'text'],'Daily Attendance',25)];
        return view('public.business.admin.hr.attendance.daily-attendance.index',$ctx);
    }
    public function store(Request $r,Access $a,AttendanceService $service)
    {
        $ctx=$a->check($r,'hr','attendance','daily-attendance','create');$doc=$service->submit($ctx['business'],$ctx['user'],$r->all());
        return back()->with('success',$doc->approval_status==='Pending'?t('Attendance pending approval.','উপস্থিতি অনুমোদনের অপেক্ষায়।'):t('Attendance saved.','উপস্থিতি সংরক্ষিত হয়েছে।'));
    }
}

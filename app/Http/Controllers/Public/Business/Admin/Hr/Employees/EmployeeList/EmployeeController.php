<?php
namespace App\Http\Controllers\Public\Business\Admin\Hr\Employees\EmployeeList;

use App\Http\Controllers\Controller;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Hr\Employees\EmployeeList\Employee;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,DocumentLocation};
use App\Services\Public\Business\Admin\Hr\Employees\EmployeeList\EmployeeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeController extends Controller
{
    public function index(Request $r,Access $a,BranchAccess $branches,DocumentLocation $location,EmployeeService $service)
    {
        $ctx=$a->check($r,'hr','employees','employee-list');abort_unless($service->ready(),503,'Run HR branch migration.');$b=$ctx['business'];$actor=$ctx['user'];$branch=$location->selectedBranch($b,$actor);
        $central=$branches->global($b,$actor);$q=Employee::where('business_id',$b->id);if(!$central)$q->whereIn('id',$service->assigned($b,$branch)->select('id'));
        $records=\App\Services\Public\Business\Admin\Shared\ListPage::page($q->orderBy('code'),$r,['code'=>'text','name'=>'text','designation'=>'text','approval_status'=>'text'],'Employees');$ids=$records->pluck('id')->all();
        $ctx+=['title'=>t('Employees','কর্মী'),'records'=>$records,'central'=>$central,'branchId'=>$branch,'permissions'=>$a->permissions($ctx,'hr','employees','employee-list'),'branches'=>$central?$branches->active($b)->orderBy('name')->get():$branches->allowed($b,$actor),'members'=>$central?BusinessUser::where('business_id',$b->id)->where('is_active',true)->where('approval_status','Approved')->orderBy('name')->get(['id','name']):collect(),'assignments'=>$central?DB::table('hr_employee_branches')->where('business_id',$b->id)->whereIn('employee_id',$ids)->get()->groupBy('employee_id'):collect(),'pending'=>$central?DB::table('hr_employee_requests')->where('business_id',$b->id)->whereIn('pending_key',$ids)->pluck('id','employee_id'):collect(),'versions'=>$central?$records->getCollection()->mapWithKeys(fn($e)=>[$e->id=>$service->version($b,(int)$e->id)]):collect()];
        return view('public.business.admin.hr.employees.employee-list.index',$ctx);
    }
    public function store(Request $r,Access $a,EmployeeService $service)
    {
        $ctx=$a->check($r,'hr','employees','employee-list','create');$doc=$service->submit($ctx['business'],$ctx['user'],$r->all());
        return back()->with('success',$doc->approval_status==='Pending'?t('Employee request pending approval.','কর্মীর আবেদন অনুমোদনের অপেক্ষায়।'):t('Employee saved.','কর্মী সংরক্ষিত হয়েছে।'));
    }
    public function update(Request $r,string $business,int $record,Access $a,EmployeeService $service)
    {
        $ctx=$a->check($r,'hr','employees','employee-list','update');$v=$r->validate(['version'=>'required|string|size:64']);$doc=$service->submit($ctx['business'],$ctx['user'],$r->all(),$record,$v['version']);
        return back()->with('success',$doc->approval_status==='Pending'?t('Employee change pending approval.','কর্মীর পরিবর্তন অনুমোদনের অপেক্ষায়।'):t('Employee updated.','কর্মীর তথ্য পরিবর্তিত হয়েছে।'));
    }
}

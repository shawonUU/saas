<?php
namespace App\Http\Controllers\Public\Business\Admin\Settings\Business\BusinessDate;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Settings\Business\BusinessDate\BranchDayClosure;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,DocumentLocation};
use App\Services\Public\Business\Admin\Settings\Business\BusinessDate\{BusinessDateService,BranchDayService};
use Illuminate\Http\Request;

class BranchDayController extends Controller
{
    public function index(Request $r,Access $access,DocumentLocation $location,BranchAccess $branches,BranchDayService $days,BusinessDateService $global)
    {
        $c=$access->check($r,'settings','business','business-date');abort_unless($days->ready(),503,'Run the branch day migration.');
        $b=$c['business'];$id=$location->selectedBranch($b,$c['user']);
        $c['branch']=$branches->active($b)->findOrFail($id);$c['state']=$days->setting($b,$id);$c['branchStatus']=$days->status($b,$id);
        $c['globalState']=$global->current($b);$c['globalStatus']=$global->status($c['globalState']);$c['version']=$days->versionFor($b,$id,$c['state']);
        $c['permissions']=$access->permissions($c,'settings','business','business-date');$c['canConfigure']=$c['permissions']['update']&&$branches->global($b,$c['user']);
        $c['closures']=BranchDayClosure::where('business_id',$b->id)->where('branch_id',$id)->latest('id')->paginate(15);
        return view('public.business.admin.settings.business.business-date.branch',$c);
    }
    public function update(Request $r,Access $access,DocumentLocation $location,BranchDayService $days)
    {
        $c=$access->check($r,'settings','business','business-date','update');$b=$c['business'];$id=$location->selectedBranch($b,$c['user']);
        $v=$r->validate(['branch_context_id'=>'required|integer','manual_mode'=>'required|boolean','alert_start_time'=>'required|date_format:H:i','closing_deadline'=>'required|date_format:H:i','version'=>'required|string|size:64']);
        abort_unless((int)$v['branch_context_id']===$id,409,'Branch changed. Reload the page.');$days->configure($b,$c['user'],$id,$v);
        return back()->with('success',t('Branch day settings saved.','শাখার দিন সেটিংস সংরক্ষিত হয়েছে।'));
    }
    public function close(Request $r,Access $access,DocumentLocation $location,BranchDayService $days)
    {
        $c=$access->check($r,'settings','business','business-date','update');$b=$c['business'];$id=$location->selectedBranch($b,$c['user']);
        $v=$r->validate(['branch_context_id'=>'required|integer','confirm_business_date'=>'required|date_format:Y-m-d','version'=>'required|string|size:64','notes'=>'nullable|string|max:1000']);
        abort_unless((int)$v['branch_context_id']===$id,409,'Branch changed. Reload the page.');$closed=$days->close($b,$c['user'],$id,$v['confirm_business_date'],$v['version'],$v['notes']??null);
        return back()->with('success',t('Branch day closed. New operational date: ','শাখার দিন বন্ধ হয়েছে। নতুন কার্যদিবস: ').$closed->next_business_date->toDateString());
    }
}

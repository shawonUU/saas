<?php
namespace App\Http\Controllers\Public\Business\Admin\Configurations\Branch;

use App\Http\Controllers\Controller;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Configurations\Branch\Branch;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};

class BranchController extends Controller
{
    public function index(Request $request,Access $access,BranchAccess $branches,MasterDataApprovalService $master)
    {
        $ctx=$access->check($request,'configurations','branch');$b=$ctx['business'];$branches->assertBusinessWide($b,$ctx['user']);
        $ctx['title']=t('Branches','শাখাসমূহ');$ctx['permissions']=$access->permissions($ctx,'configurations','branch');$ctx['owner']=$ctx['user']->isOwnerOf($b);
        $ctx['records']=\App\Services\Public\Business\Admin\Shared\ListPage::page(Branch::where('business_id',$b->id)->orderByDesc('is_default')->orderBy('id'),$request,['code'=>'text','name'=>'text','address'=>'text','approval_status'=>'text'],'Branches');
        $ctx['pending']=$master->pendingChanges($b,'branch',$ctx['records']->pluck('id')->all());$ctx['activeBranches']=$branches->active($b)->orderBy('name')->get();
        $ctx['members']=$ctx['owner']?BusinessUser::with('role')->where('business_id',$b->id)->orderBy('name')->get()->reject(fn($u)=>$u->isOwnerOf($b)||$u->role?->is_owner):collect();
        $ctx['pendingMemberships']=$ctx['owner']?DB::table('branch_access_requests')->where('business_id',$b->id)->where('approval_status','Pending')->pluck('id','target_user_id')->all():[];
        $ctx['assignments']=$ctx['owner']?DB::table('business_user_branches')->where('business_id',$b->id)->get()->groupBy('business_user_id'):collect();
        return view('public.business.admin.configurations.branch.index',$ctx);
    }
    public function store(Request $request,Access $access,MasterDataApprovalService $master)
    {
        $c=$access->check($request,'configurations','branch',null,'create');
        $d=$master->submit($c['business'],$c['user'],'branch','create',$request->only('code','name','name_bn','address','phone')+['is_active'=>true]);return back()->with('success',$master->message($d));
    }
    public function update(Request $request,string $business,int $record,Access $access,MasterDataApprovalService $master)
    {
        $c=$access->check($request,'configurations','branch',null,'update');
        $d=$master->submit($c['business'],$c['user'],'branch','update',$request->only('name','name_bn','address','phone'),$record);return back()->with('success',$master->message($d));
    }
    public function assign(Request $request,string $business,int $member,Access $access,\App\Services\Public\Business\Admin\Configurations\Branch\BranchMembershipService $memberships)
    {
        $c=$access->check($request,'authorization','users',null,'update');abort_unless($c['user']->isOwnerOf($c['business']),403);
        $v=$request->validate(['branch_ids'=>'nullable|array','branch_ids.*'=>'required|integer|distinct|min:1','all_branches'=>'required|boolean']);
        $d=$memberships->submit($c['business'],$c['user'],$member,$v['branch_ids']??[],(bool)$v['all_branches']);return back()->with('success',$d->approval_status==='Pending'?t('Branch access change submitted for approval.','শাখার অ্যাক্সেস পরিবর্তন অনুমোদনের জন্য জমা হয়েছে।'):t('Branch access updated.','শাখার অ্যাক্সেস হালনাগাদ হয়েছে।'));
    }
    public function switch(Request $request,BranchAccess $branches)
    {
        $business=$request->attributes->get('current_business');$user=Auth::guard('business_admin')->user();
        $v=$request->validate(['branch_id'=>'required|integer|min:1']);abort_unless($branches->allowed($business,$user)->contains('id',(int)$v['branch_id']),403);
        $request->session()->put($branches->sessionKey($business,$user),(int)$v['branch_id']);
        return redirect()->route('business.admin.dashboard',['business'=>$business->domain]);
    }
}

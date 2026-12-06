<?php
namespace App\Http\Controllers\Public\Business\Admin\Configurations\Products;

use App\Http\Controllers\Controller;
use App\Models\Configurations\Variant;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,DocumentLocation};
use App\Services\Public\Business\Admin\Configurations\Products\{BranchCatalogPricing,BranchCatalogApprovalService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BranchCatalogController extends Controller
{
    public function index(Request $r,Access $access,BranchCatalogPricing $pricing,BranchCatalogApprovalService $service)
    {
        $v=$access->check($r,'configurations','products');$b=$v['business'];$branch=app(DocumentLocation::class)->selectedBranch($b,$v['user']);
        $search=trim($r->validate(['search'=>'nullable|string|max:100'])['search']??'');
        $records=Variant::with(['product','size','color'])->where('business_id',$b->id)->whereNull('deleted_at')->where('is_active',true)->whereHas('product',fn($q)=>$q->where('business_id',$b->id)->where('is_active',true)->where('is_ingredient',false)->whereNull('deleted_at'));
        if($search!=='')$records->where(fn($q)=>$q->where('sku','like','%'.$search.'%')->orWhereHas('product',fn($p)=>$p->where('business_id',$b->id)->where('name','like','%'.$search.'%')));
        $perPage=(int)$r->query('per_page',25);if(!in_array($perPage,[10,15,25,50,100],true))$perPage=25;
        $records=$records->orderBy('id')->paginate($perPage)->withQueryString();$rows=$pricing->overrides($b,$branch,$records->pluck('id')->all());
        $pending=DB::table('branch_variant_requests')->where('business_id',$b->id)->where('branch_id',$branch)->whereIn('variant_id',$records->pluck('id'))->where('approval_status','Pending')->pluck('id','variant_id');
        $latest=DB::table('branch_variant_requests')->where('business_id',$b->id)->where('branch_id',$branch)->whereIn('variant_id',$records->pluck('id'))->selectRaw('MAX(id) as id')->groupBy('variant_id');
        $v['approvalStatuses']=DB::table('branch_variant_requests')->where('business_id',$b->id)->where('branch_id',$branch)->whereIn('id',$latest)->pluck('approval_status','variant_id');
        $v+=['title'=>t('Branch Prices & Availability','শাখার মূল্য ও পণ্যের প্রাপ্যতা'),'branch'=>app(BranchAccess::class)->active($b)->findOrFail($branch),'records'=>$records,'overrides'=>$rows,'pending'=>$pending,'search'=>$search,'permissions'=>$access->permissions($v,'configurations','products')];
        $v['versions']=$records->getCollection()->mapWithKeys(fn($record)=>[$record->id=>$service->version($service->state($b,$branch,$record,$rows->get($record->id),true))]);
        return view('public.business.admin.configurations.products.branch-settings.index',$v);
    }
    public function update(Request $r,string $business,int $record,Access $access,BranchCatalogApprovalService $service)
    {
        $v=$access->check($r,'configurations','products',null,'update');$d=$r->validate(['branch_id'=>'required|integer|min:1','version'=>'required|string|size:64','available'=>'required|boolean','price'=>'nullable|numeric|decimal:0,2|min:0|max:9999999999.99','reset'=>'nullable|boolean']);
        $doc=$service->submit($v['business'],$v['user'],(int)$d['branch_id'],$record,$d,$d['version']);
        return back()->with('success',$doc->approval_status==='Approved'?t('Branch product settings updated.','শাখার পণ্য সেটিংস হালনাগাদ হয়েছে।'):t('Submitted for approval.','অনুমোদনের জন্য পাঠানো হয়েছে।'));
    }
}

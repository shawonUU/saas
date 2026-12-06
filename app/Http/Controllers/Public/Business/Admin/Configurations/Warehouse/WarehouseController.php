<?php
namespace App\Http\Controllers\Public\Business\Admin\Configurations\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Configurations\Warehouse;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    private function context(Request $r,Access $a,string $permission='view'): array
    {
        $legacy=$r->routeIs('business.admin.settings.locations.warehouses.*');
        $ctx=$legacy?$a->check($r,'settings','locations','warehouses',$permission):$a->check($r,'configurations','warehouse',null,$permission);
        app(BranchAccess::class)->assertBusinessWide($ctx['business'],$ctx['user']);
        $ctx['permissions']=$legacy?$a->permissions($ctx,'settings','locations','warehouses'):$a->permissions($ctx,'configurations','warehouse');
        $ctx['warehouseRoute']=$legacy?'business.admin.settings.locations.warehouses':'business.admin.configurations.warehouse';return $ctx;
    }
    public function index(Request $r,Access $a,BranchAccess $branches,MasterDataApprovalService $master)
    {
        $v=$this->context($r,$a);$b=$v['business'];app(Inventory::class)->main($b);
        $v['title']=t('Warehouses','গুদামসমূহ');$v['records']=\App\Services\Public\Business\Admin\Shared\ListPage::page(Warehouse::where('business_id',$b->id)->whereNull('deleted_at')->with('branch')->orderBy('branch_id')->orderBy('id'),$r,['code'=>'text','name'=>'text','branch_id'=>'number','approval_status'=>'text'],'Warehouses');
        $v['branches']=$branches->active($b)->orderByDesc('is_default')->orderBy('name')->get();$v['pending']=$master->pendingChanges($b,'warehouse',$v['records']->pluck('id')->all());
        return view('public.business.admin.configurations.warehouse.index',$v);
    }
    public function store(Request $r,Access $a,MasterDataApprovalService $master,BranchAccess $branches)
    {
        $v=$this->context($r,$a,'create');$b=$v['business'];$data=$r->only('code','name','branch_id');
        if(!$branches->multiple($b)&&!isset($data['branch_id']))$data['branch_id']=$branches->ensureDefault($b)->id;
        $d=$master->submit($b,$v['user'],'warehouse','create',$data+['is_active'=>true]);return back()->with('success',$master->message($d));
    }
    public function update(Request $r,string $business,int $record,Access $a,MasterDataApprovalService $master)
    {
        $v=$this->context($r,$a,'update');$d=$master->submit($v['business'],$v['user'],'warehouse','update',$r->only('name'),$record);return back()->with('success',$master->message($d));
    }
}

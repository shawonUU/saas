<?php
namespace App\Http\Controllers\Public\Business\Admin\Inventory\Movements\StockTransfer;

use App\Http\Controllers\Controller;
use App\Models\Configurations\{Warehouse,Variant};
use App\Models\Inventory\{WarehouseStock,StockTransfer};
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use App\Services\Public\Business\Admin\Inventory\Movements\StockTransfer\StockTransferService;
use Illuminate\Http\Request;

class StockTransferController extends Controller
{
    public function transfers(Request $r,Access $a)
    {
        $v=$a->check($r,'inventory','movements','stock-transfer');$b=$v['business'];$v['title']='Stock Transfers';
        $branches=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class);$allowed=$branches->warehouseIds($b,$v['user'],false);$local=$branches->warehouseIds($b,$v['user']);
        $v['permissions']=$a->permissions($v,'inventory','movements','stock-transfer');
        $v['records']=Lists::page(StockTransfer::where('business_id',$b->id)->whereNull('deleted_at')->whereIn('from_warehouse_id',$allowed)->whereIn('to_warehouse_id',$allowed)->where(fn($q)=>$q->whereIn('from_warehouse_id',$local)->orWhereIn('to_warehouse_id',$local)),$r,['id'=>'number','transfer_no'=>'text','from_warehouse_id'=>'number','to_warehouse_id'=>'number','approval_status'=>'text','posting_status'=>'text','created_at'=>'date','posted_at'=>'date']);
        $v['warehouses']=Warehouse::where('business_id',$b->id)->whereIn('id',$allowed)->whereNull('deleted_at')->where('is_active',true)->with('branch')->get();$v['sourceWarehouses']=$v['warehouses']->whereIn('id',$local);
        $v['variants']=Variant::where('business_id',$b->id)->whereNull('deleted_at')->where('is_active',true)->orderBy('sku')->get();
        $v['stocks']=WarehouseStock::where('business_id',$b->id)->whereIn('warehouse_id',$local)->get()->groupBy('warehouse_id');
        return view('public.business.admin.retail.warehouses.transfers',$v);
    }
    public function transfer(Request $r,Access $a,StockTransferService $service)
    {
        $v=$a->check($r,'inventory','movements','stock-transfer','create');
        $document=$service->submit($v['business'],$v['user'],$r->all());
        return back()->with('success',$document->posting_status==='posted'?t('Stock transferred.','স্টক স্থানান্তর হয়েছে।'):t('Transfer document saved. Status: ','স্থানান্তর সংরক্ষিত। অবস্থা: ').$document->approval_status);
    }
}

<?php
namespace App\Http\Controllers\Public\Business\Admin\Inventory\Movements\StockAdjustment;

use App\Http\Controllers\Controller;
use App\Models\Configurations\Variant;
use App\Models\Public\Business\Admin\Inventory\Movements\StockAdjustment\StockAdjustment;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Inventory\Movements\StockAdjustment\StockAdjustmentService;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;

class StockAdjustmentController extends Controller
{
    public function adjustment(Request $r,Access $a)
    {
        $v=$a->check($r,'inventory','movements','stock-adjustment');$b=$v['business'];$v['title']='Stock Adjustment';
        $branches=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class);$local=$branches->warehouseIds($b,$v['user']);$v['warehouses']=$branches->warehouses($b,$v['user'])->whereNull('deleted_at')->where('is_active',true)->orderByDesc('is_default')->orderBy('name')->get();
        $v['permissions']=$a->permissions($v,'inventory','movements','stock-adjustment');
        $v['variants']=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchStockQuery::class)->variants($b,$v['user'])->whereNull('deleted_at')->where('is_active',true)->orderBy('sku')->get();
        $v['records']=Lists::page(StockAdjustment::where('business_id',$b->id)->whereNull('deleted_at')->whereIn('warehouse_id',$local),$r,['id'=>'number','code'=>'text','warehouse_id'=>'number','variant_id'=>'number','quantity'=>'number','unit_cost'=>'number','note'=>'text','approval_status'=>'text','posting_status'=>'text','created_at'=>'date','posted_at'=>'date']);
        return view('public.business.admin.retail.stock.adjustment',$v);
    }
    public function adjust(Request $r,Access $a,StockAdjustmentService $service)
    {
        $v=$a->check($r,'inventory','movements','stock-adjustment','create');
        $document=$service->submit($v['business'],$v['user'],$r->all());
        return back()->with('success',$document->posting_status==='posted'?t('Stock adjusted.','স্টক সমন্বয় হয়েছে।'):t('Adjustment document saved. Status: ','সমন্বয় সংরক্ষিত। অবস্থা: ').$document->approval_status);
    }
}

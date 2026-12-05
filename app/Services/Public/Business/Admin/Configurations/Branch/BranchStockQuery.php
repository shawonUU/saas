<?php
namespace App\Services\Public\Business\Admin\Configurations\Branch;
use App\Models\{Business,BusinessUser};
use App\Models\Configurations\Variant;
use Illuminate\Support\Facades\DB;
final class BranchStockQuery
{
    public function variants(Business $business,BusinessUser $actor)
    {
        $access=app(BranchAccess::class);
        if(!$access->multiple($business))return Variant::where('business_id',$business->id)->with('product');
        $ids=$access->warehouseIds($business,$actor);
        $stocks=DB::table('warehouse_stocks')->where('warehouse_stocks.business_id',$business->id)->whereIn('warehouse_id',$ids)->whereColumn('warehouse_stocks.variant_id','variants.id')->selectRaw('COALESCE(SUM(quantity),0)');
        // Derived table permits existing filter/sort/export on the local stock alias.
        $local=DB::table('variants')->where('business_id',$business->id)->select('id','business_id','product_id','sku','price','cost','is_active','deleted_at','created_at')->selectSub($stocks,'stock');
        return Variant::query()->fromSub($local,'variants')->with('product');
    }
}

<?php
namespace App\Services\Public\Business\Admin\Configurations\Branch;

use App\Models\Business;
use App\Models\Configurations\{Variant,Warehouse};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** One public storefront still fulfills from the primary MAIN warehouse. Never read the staff session. */
final class PrimaryWarehouseAvailability
{
    private function warehouses(Business $business)
    {
        return Warehouse::where('business_id',$business->id)->where('code','MAIN')->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')->whereIn('branch_id',DB::table('branches')->where('business_id',$business->id)->where('is_default',true)->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')->select('id'));
    }
    public function location(Business $business): array
    {
        if(DB::transactionLevel()<1)throw ValidationException::withMessages(['warehouse_id'=>'Online allocation requires a transaction.']);
        // Existing MAIN is provisioned by the standard business inventory service if absent.
        app(\App\Services\Public\Business\Admin\Inventory\Movements\Inventory::class)->main($business);
        $warehouse=$this->warehouses($business)->lockForUpdate()->first();
        if(!$warehouse)throw ValidationException::withMessages(['warehouse_id'=>'The storefront fulfillment warehouse is unavailable.']);
        app(DocumentLocation::class)->verify($business,(int)$warehouse->branch_id,(int)$warehouse->id);
        return ['branch_id'=>(int)$warehouse->branch_id,'warehouse_id'=>(int)$warehouse->id];
    }
    private function stockQuery(Business $business)
    {
        return DB::table('warehouse_stocks as s')->where('s.business_id',$business->id)->whereIn('s.warehouse_id',$this->warehouses($business)->select('id'));
    }
    public function selectStock(Business $business,$query)
    {
        return $query->select('variants.*')->selectSub($this->stockQuery($business)->whereColumn('s.variant_id','variants.id')->selectRaw('COALESCE(SUM(s.quantity),0)'),'sellable_stock');
    }
    public function quantity(Business $business,Variant $variant): float
    {
        abort_unless((int)$variant->business_id===(int)$business->id,403);
        return max(0,min((float)$variant->stock,(float)$this->stockQuery($business)->where('s.variant_id',$variant->id)->sum('s.quantity')));
    }
    public function assertCourierLocation(Business $business,object $order): void
    {
        $location=app(SalesLocation::class)->identity($business,$order);
        if($location['warehouse_id']!==null&&!$this->warehouses($business)->whereKey($location['warehouse_id'])->where('branch_id',$location['branch_id'])->exists())throw ValidationException::withMessages(['courier'=>'The configured courier pickup belongs to the primary MAIN warehouse. Use manual fulfillment for other locations.']);
    }
}

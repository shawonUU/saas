<?php
namespace App\Services\Public\Business\Admin\Inventory\Movements;
use App\Models\Business;
use App\Models\Configurations\Variant;
use App\Models\Inventory\StockMovement;
use App\Models\Configurations\Warehouse;
use App\Models\Inventory\WarehouseStock;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
class Inventory {
 public function main(Business $business):Warehouse {
  return Warehouse::firstOrCreate(['business_id'=>$business->id,'code'=>'MAIN'],['name'=>'Main Warehouse','is_default'=>true,'is_active'=>true,'approval_status'=>'Approved']);
 }
 // Call within DB::transaction. All changes also update aggregate variant stock.
 public function move(Business $business,Variant $variant,float $quantity,string $kind,float $cost,string $source,?int $sourceId=null,string $note='',?int $warehouseId=null):void {
  \App\Services\Public\Business\Admin\Configurations\Products\CatalogPostingGuard::checkVariant($business,(int)$variant->id,$source);
  InventoryPostingGuard::check($business,$source,$sourceId);
  \App\Services\Public\Business\Admin\Sales\SalesPostingGuard::check($business,$source,$sourceId);
  if($source==='purchase' && (DB::transactionLevel()<1 || !DB::table('purchases')->where('business_id',$business->id)->where('id',$sourceId)->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first()))throw ValidationException::withMessages(['purchase'=>'Receipt posting is not authorized.']);
  $variant=Variant::where('business_id',$business->id)->lockForUpdate()->findOrFail($variant->id);
  $warehouse=$warehouseId ? Warehouse::where('business_id',$business->id)->whereNull('deleted_at')->where('is_active',true)->findOrFail($warehouseId) : $this->main($business);
  $branches=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class);
  if($branches->ready()){
   abort_unless($branches->active($business)->whereKey($warehouse->branch_id)->exists(),422,'Warehouse branch is unavailable.');
   $saleLocation=in_array($source,['order','order_cancel','return'],true)?app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->postingWarehouse($business,$source,$sourceId):null;
   if($saleLocation!==null)abort_unless($saleLocation===(int)$warehouse->id,422,'Sales posting warehouse does not match the source document.');
   if($branches->multiple($business)&&$saleLocation===null&&!in_array($source,['stock_in','transfer','stock_adjustment','restaurant_wastage','restaurant_production','purchase','purchase_return'],true))abort_unless((int)$warehouse->branch_id===(int)$branches->ensureDefault($business)->id,422,'This posting source is not migrated for secondary branches.');
   if(in_array($source,['purchase','purchase_return'],true)){
    $receiptId=$source==='purchase'?$sourceId:DB::table('purchase_returns')->where('business_id',$business->id)->where('id',$sourceId)->value('purchase_id');
    $receipt=DB::table('purchases')->where('business_id',$business->id)->where('id',$receiptId)->first();
    abort_unless($receipt&&(int)$receipt->warehouse_id===(int)$warehouse->id&&(int)$receipt->branch_id===(int)$warehouse->branch_id,422,'Purchase posting warehouse does not match receipt.');
   }
   if(in_array($source,['stock_in','transfer','stock_adjustment','restaurant_wastage','restaurant_production'],true)){
    $table=match($source){'stock_in'=>'stock_in_receipts','transfer'=>'stock_transfers','stock_adjustment'=>'stock_adjustments','restaurant_wastage'=>'restaurant_wastages','restaurant_production'=>'restaurant_productions'};
    $doc=DB::table($table)->where('business_id',$business->id)->where('id',$sourceId)->first();
    if ($source === 'stock_in') {
     abort_unless((int) $doc?->branch_id === (int) $warehouse->branch_id && $kind === 'stock_in' && $quantity > 0, 422);
     $item = DB::table('stock_in_items')->where('business_id', $business->id)->where('stock_in_receipt_id', $sourceId)
      ->where('variant_id', $variant->id)->whereNull('deleted_at')->lockForUpdate()->first();
     abort_unless($item && (float) $item->quantity === $quantity && (float) $item->unit_cost === $cost, 422);
     abort_if(StockMovement::where('business_id', $business->id)->where('source_type', 'stock_in')
      ->where('source_id', $sourceId)->where('variant_id', $variant->id)->exists(), 422);
    }
    $expected=$source==='transfer'?($kind==='transfer_out'?$doc?->from_warehouse_id:($kind==='transfer_in'?$doc?->to_warehouse_id:null)):$doc?->warehouse_id;
    abort_unless($expected&&(int)$expected===(int)$warehouse->id,422,'Posting warehouse does not match the approved document.');
   }
  }
  $operationalDate=app(\App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BranchDayService::class)->postingDate($business,$warehouse->branch_id===null?null:(int)$warehouse->branch_id);
  $location=WarehouseStock::firstOrCreate(['business_id'=>$business->id,'warehouse_id'=>$warehouse->id,'variant_id'=>$variant->id],['quantity'=>0]);
  $location=WarehouseStock::whereKey($location->id)->lockForUpdate()->firstOrFail();
  $next=round((float)$location->quantity+$quantity,3);
  if($next<-.0001)throw ValidationException::withMessages(['stock'=>"Insufficient stock for {$variant->sku} at {$warehouse->name}. Available: {$location->quantity}"]);
  $aggregate=round((float)$variant->stock+$quantity,3);
  if($aggregate<-.0001)throw ValidationException::withMessages(['stock'=>'Aggregate stock cannot be negative.']);
  $location->update(['quantity'=>$next]);$variant->update(['stock'=>$aggregate]);
  StockMovement::create(['business_id'=>$business->id,'branch_id'=>$warehouse->branch_id,'branch_business_date'=>$operationalDate,'variant_id'=>$variant->id,'warehouse_id'=>$warehouse->id,'quantity'=>$quantity,'kind'=>$kind,'unit_cost'=>$cost,'source_type'=>$source,'source_id'=>$sourceId,'note'=>$note]);
 }
}

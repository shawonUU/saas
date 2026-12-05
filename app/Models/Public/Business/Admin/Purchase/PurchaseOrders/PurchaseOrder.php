<?php
namespace App\Models\Public\Business\Admin\Purchase\PurchaseOrders;
use Illuminate\Database\Eloquent\Model;
class PurchaseOrder extends Model { use \App\Models\Concerns\ErpCrud;protected $table='purchase_orders';protected $guarded=[];public function warehouse(){return $this->belongsTo(\App\Models\Configurations\Warehouse::class,'warehouse_id');}public function items(){return $this->hasMany(PurchaseOrderItem::class,'purchase_order_id');} public function receipts(){return $this->hasMany(PurchaseOrderReceipt::class,'purchase_order_id');}}

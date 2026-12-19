<?php
namespace App\Models\Ecommerce;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\ErpCrud;
class ReturnRequest extends Model
{
    use ErpCrud;
    protected $table='ecommerce_return_requests';
    protected $guarded=[];
    protected function casts(): array {return ['quantity'=>'decimal:3','restock'=>'boolean','reviewed_at'=>'datetime'];}
    public function order(){return $this->belongsTo(\App\Models\Public\Business\Admin\Sales\Orders\Order::class);}
    public function item(){return $this->belongsTo(\App\Models\Public\Business\Admin\Sales\Orders\OrderItem::class,'order_item_id');}
    public function saleReturn(){return $this->belongsTo(\App\Models\Public\Business\Admin\Sales\Returns\SaleReturn::class,'sale_return_id');}
}

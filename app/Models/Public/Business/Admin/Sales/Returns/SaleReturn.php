<?php
namespace App\Models\Public\Business\Admin\Sales\Returns;
use Illuminate\Database\Eloquent\Model;
class SaleReturn extends Model
{
    use \App\Models\Concerns\ErpCrud;
    protected $table='returns';
    protected $guarded=[];
    protected static function booted(): void
    {
        static::updating(function(self $row){
            if($row->isDirty(['business_id','branch_id','warehouse_id']))throw \Illuminate\Validation\ValidationException::withMessages(['branch_id'=>'Document location cannot be changed.']);
        });
    }
    protected function casts():array {return ['amount'=>'decimal:2','refunded'=>'decimal:2','posted_at'=>'datetime'];}
    public function scopePosted($query){return $query->where(fn($q)=>$q->whereNull('posting_status')->orWhere(fn($posted)=>$posted->where('posting_status','posted')->where('approval_status','Approved')));}
    public function items(){return $this->hasMany(ReturnItem::class,'return_id');}
    public function order(){return $this->belongsTo(\App\Models\Public\Business\Admin\Sales\Orders\Order::class,'order_id');}
}

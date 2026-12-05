<?php
namespace App\Models\Public\Business\Admin\Sales\Orders;
use Illuminate\Database\Eloquent\Model;
class SaleActionRequest extends Model
{
    use \App\Models\Concerns\ErpCrud;
    protected $table='sales_action_requests';
    protected static function booted(): void
    {
        static::updating(function(self $row){
            if($row->isDirty(['business_id','branch_id','warehouse_id']))throw \Illuminate\Validation\ValidationException::withMessages(['branch_id'=>'Sales document location cannot be changed.']);
        });
    }
    protected $guarded=[];
}

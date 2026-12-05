<?php

namespace App\Models\Configurations;

use App\Models\Concerns\ErpCrud;
use App\Models\Inventory\WarehouseStock;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use ErpCrud;

    protected $table = 'warehouses';

    protected $guarded = [];

    protected $attributes=['approval_status'=>'Approved'];
    protected static function booted(): void
    {
        static::creating(function(self $row){
            $access=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class);if(!$access->ready())return;
            $business=\App\Models\Business::findOrFail($row->business_id);
            if(!$row->branch_id)$row->branch_id=$access->ensureDefault($business)->id;
            abort_unless($access->active($business)->whereKey($row->branch_id)->exists(),422,'Invalid warehouse branch.');
        });
        static::updating(function(self $row){
            if(app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->ready()&&$row->isDirty(['branch_id','business_id','code']))throw \Illuminate\Validation\ValidationException::withMessages(['warehouse'=>'Warehouse identity and branch cannot be changed. Create a new warehouse and transfer stock.']);
        });
    }
    public function branch(){return $this->belongsTo(\App\Models\Public\Business\Admin\Configurations\Branch\Branch::class,'branch_id');}
    public function stocks()
    {
        return $this->hasMany(WarehouseStock::class, 'warehouse_id');
    }
}

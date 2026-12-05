<?php
namespace App\Models\Public\Business\Admin\Configurations\Branch;

use App\Models\Configurations\{BaseConfiguration,Warehouse};

class Branch extends BaseConfiguration
{
    protected $table='branches';
    public function warehouses(){return $this->hasMany(Warehouse::class,'branch_id');}
}

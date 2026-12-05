<?php
namespace App\Models\Public\Business\Admin\Inventory\Movements\StockAdjustment;

use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;

class StockAdjustment extends Model
{
    use ErpCrud;
    protected $table='stock_adjustments';
    protected $guarded=[];
    protected function casts(): array { return ['quantity'=>'decimal:3','unit_cost'=>'decimal:2','posted_at'=>'datetime']; }
}

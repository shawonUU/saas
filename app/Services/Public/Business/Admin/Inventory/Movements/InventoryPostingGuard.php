<?php
namespace App\Services\Public\Business\Admin\Inventory\Movements;

use App\Models\Business;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;

class InventoryPostingGuard
{
    public static function check(Business $business,string $source,?int $id): void
    {
        $tables=['stock_in'=>'stock_in_receipts','transfer'=>'stock_transfers','stock_adjustment'=>'stock_adjustments','restaurant_wastage'=>'restaurant_wastages','restaurant_production'=>'restaurant_productions'];
        if ($source==='adjustment') throw ValidationException::withMessages(['approval'=>'Use an approved Stock Adjustment document.']);
        if (!isset($tables[$source])) return;
        $table=$tables[$source];
        if (DB::transactionLevel()<1 || !$id || !Schema::hasColumn($table,'posting_status') || !DB::table($table)->where('business_id',$business->id)->where('id',$id)->whereNull('deleted_at')->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first()) throw ValidationException::withMessages(['approval'=>'Inventory document posting is not authorized.']);
    }
}

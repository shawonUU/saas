<?php

namespace App\Models\Retail;

use App\Models\Concerns\ErpCrud;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourierShipment extends Model
{
    use ErpCrud;
    protected $table = 'courier_shipments';
    protected $guarded = [];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}

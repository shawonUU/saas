<?php

namespace App\Models\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment;

use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;

class DeliveryChangeRequest extends Model
{
    use ErpCrud;

    protected $table = 'delivery_change_requests';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['details' => 'array', 'expected_version' => 'integer', 'posted_at' => 'datetime'];
    }
}

<?php

namespace App\Models\Public\Business\Admin\Sales\Orders;

use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use ErpCrud;

    protected $table = 'orders';

    protected static function booted(): void
    {
        static::updating(function(self $row){
            if($row->isDirty(['business_id','branch_id','warehouse_id']))throw \Illuminate\Validation\ValidationException::withMessages(['branch_id'=>'Sales document location cannot be changed.']);
        });
    }
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'restaurant_closed_at' => 'datetime',
            'restaurant_version' => 'integer',
            'restaurant_workflow' => 'array',
            'guest_count' => 'integer',
            'restaurant_tendered' => 'decimal:2',
            'restaurant_change' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }
}

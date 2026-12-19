<?php

namespace App\Models\Public\Business\Admin\Sales\Orders;

use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use ErpCrud;

    public const CHANNELS = ['online', 'admin'];
    public const TYPES = ['standard', 'retail_pos', 'restaurant'];

    protected $table = 'orders';
    protected $attributes = [
        'channel' => 'admin', 'order_type' => 'standard',
        'delivery_status' => 'pending', 'delivery_method' => 'courier',
        'delivery_attempts' => 0, 'delivery_version' => 1,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $row): void {
            if (!in_array($row->channel, self::CHANNELS, true)
                || !in_array($row->order_type, self::TYPES, true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'channel' => t('Choose a valid order source and type.', 'সঠিক অর্ডারের উৎস ও ধরন নির্বাচন করুন।'),
                ]);
            }
        });
        static::updating(function(self $row){
            if($row->isDirty(['business_id','branch_id','warehouse_id']))throw \Illuminate\Validation\ValidationException::withMessages(['branch_id'=>'Sales document location cannot be changed.']);
            if ($row->isDirty(['channel', 'order_type'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'channel' => t('The original order source and type cannot be changed.', 'অর্ডারের মূল উৎস ও ধরন পরিবর্তন করা যাবে না।'),
                ]);
            }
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
            'delivery_ready_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
            'delivery_returned_at' => 'datetime',
            'delivery_attempts' => 'integer',
            'delivery_version' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }
}

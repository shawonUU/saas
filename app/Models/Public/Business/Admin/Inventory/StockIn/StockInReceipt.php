<?php

namespace App\Models\Public\Business\Admin\Inventory\StockIn;

use App\Models\Concerns\ErpCrud;
use App\Models\Configurations\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockInReceipt extends Model
{
    use ErpCrud;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['total' => 'decimal:2', 'posted_at' => 'datetime', 'posting_business_date' => 'date'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockInItem::class, 'stock_in_receipt_id');
    }
}

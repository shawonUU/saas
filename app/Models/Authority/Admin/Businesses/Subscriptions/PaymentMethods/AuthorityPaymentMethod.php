<?php

namespace App\Models\Authority\Admin\Businesses\Subscriptions\PaymentMethods;

use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AuthorityPaymentMethod extends Model
{
    use ErpCrud, SoftDeletes;

    protected $table = 'authority_payment_methods';
    protected $guarded = [];
    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'is_active' => 'boolean'];
    }

    public function isReady(): bool
    {
        return $this->is_active && $this->approval_status === 'Approved'
            && !$this->deleted_at && ($this->type === 'manual'
                || (!empty($this->credentials['store_id']) && !empty($this->credentials['store_password'])
                    && !(app()->environment('production') && !empty($this->credentials['sandbox']))));
    }
}

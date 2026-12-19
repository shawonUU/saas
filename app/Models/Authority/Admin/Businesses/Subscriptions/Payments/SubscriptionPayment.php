<?php

namespace App\Models\Authority\Admin\Businesses\Subscriptions\Payments;

use App\Models\{Business, BusinessSubscription, SubscriptionPlan};
use App\Models\Authority\Admin\Businesses\Subscriptions\PaymentMethods\AuthorityPaymentMethod;
use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class SubscriptionPayment extends Model
{
    use ErpCrud, SoftDeletes;

    public const STATUSES = ['pending', 'paid', 'review', 'failed', 'cancelled', 'rejected'];
    protected $table = 'subscription_payments';
    protected $guarded = [];
    protected $hidden = ['gateway_credentials', 'gateway_url', 'gateway_session_key', 'proof_path', 'request_hash', 'method_reference_hash'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'gateway_net_amount' => 'decimal:2', 'billing_interval' => 'integer', 'method_snapshot' => 'array',
            'is_basic_plan' => 'boolean', 'gateway_credentials' => 'encrypted:array', 'gateway_risk_level' => 'integer',
            'gateway_started_at' => 'datetime', 'gateway_validated_at' => 'datetime', 'paid_at' => 'datetime',
            'reviewed_at' => 'datetime', 'activated_at' => 'datetime', 'period_starts_at' => 'datetime', 'period_ends_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $payment): void {
            if ($payment->isDirty(['business_id', 'plan_id', 'payment_method_id', 'reference', 'request_key', 'request_hash',
                'kind', 'plan_name', 'amount', 'currency', 'billing_cycle', 'billing_interval', 'is_basic_plan', 'payment_reference', 'method_reference_hash', 'method_snapshot'])) {
                throw ValidationException::withMessages(['payment' => t('The original subscription payment cannot be changed.', 'মূল সাবস্ক্রিপশন পেমেন্ট পরিবর্তন করা যাবে না।')]);
            }
            if ($payment->getOriginal('status') === 'paid' && $payment->isDirty(['status', 'subscription_id', 'paid_at', 'activated_at', 'period_starts_at', 'period_ends_at'])) {
                throw ValidationException::withMessages(['payment' => t('A confirmed subscription payment is read-only.', 'নিশ্চিত সাবস্ক্রিপশন পেমেন্ট পরিবর্তন করা যাবে না।')]);
            }
        });
    }

    public function business() { return $this->belongsTo(Business::class); }
    public function plan() { return $this->belongsTo(SubscriptionPlan::class); }
    public function method() { return $this->belongsTo(AuthorityPaymentMethod::class, 'payment_method_id')->withTrashed(); }
    public function subscription() { return $this->belongsTo(BusinessSubscription::class, 'subscription_id'); }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'paid' => t('Paid and activated', 'পরিশোধ ও সক্রিয় হয়েছে'),
            'review' => t('Payment needs review', 'পেমেন্ট যাচাই প্রয়োজন'),
            'failed' => t('Payment failed', 'পেমেন্ট ব্যর্থ'),
            'cancelled' => t('Cancelled', 'বাতিল'),
            'rejected' => t('Rejected', 'প্রত্যাখ্যাত'),
            default => t('Awaiting payment confirmation', 'পেমেন্ট নিশ্চিত হওয়ার অপেক্ষায়'),
        };
    }
}

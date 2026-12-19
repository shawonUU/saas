<?php

namespace App\Services\Authority\Admin\Businesses\Subscriptions\Payments;

use App\Models\{AuthorityUser, Business, BusinessSubscription, BusinessUser, Module, SubscriptionPlan};
use App\Models\Authority\Admin\Businesses\Subscriptions\PaymentMethods\AuthorityPaymentMethod;
use App\Models\Authority\Admin\Businesses\Subscriptions\Payments\SubscriptionPayment;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use App\Services\Public\Business\Admin\Settings\Subscription\SubscriptionBillingAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Platform subscription receipts; never post a tenant sales/payment journal. */
final class SubscriptionBillingService
{
    public function current(Business $business): ?BusinessSubscription
    {
        return BusinessSubscription::with('plan')->where('business_id', $business->id)
            ->where('subscription_status', 'active')->where('is_active', true)->where('approval_status', 'Approved')
            ->whereNull('canceled_at')->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->whereHas('plan', fn ($q) => $q->where('business_category_id', $business->category_id)
                ->where('is_active', true)->where('approval_status', 'Approved'))
            ->latest('starts_at')->latest('id')->first();
    }

    public function plans(Business $business)
    {
        $plans = SubscriptionPlan::with(['modules' => fn ($q) => $q->where('is_enabled', true)->where('is_active', true)
            ->where('approval_status', 'Approved')])->where('business_category_id', $business->category_id)
            ->where('is_active', true)->where('approval_status', 'Approved')->orderBy('sort_order')->orderBy('price')->get();
        $names = Module::where('is_active', true)->where('approval_status', 'Approved')->get()->keyBy('id');
        return $plans->each(function ($plan) use ($names): void {
            $plan->setAttribute('featureLabels', $plan->modules->map(fn ($feature) => $names->get($feature->module_id))
                ->filter()->map(fn ($module) => navName($module))->values()->all());
        });
    }

    public function methods()
    {
        return AuthorityPaymentMethod::where('is_active', true)->where('approval_status', 'Approved')->orderBy('name')->get()
            ->filter(fn ($method) => $method->isReady())->values();
    }

    public function canReview(AuthorityUser $actor, string $action = 'update'): bool
    {
        $access = app(AuthorityAccess::class);
        return $access->can($actor, 'businesses', 'subscriptions', 'payments', $action)
            && $access->extra($actor, 'subscription.payment.manage');
    }

    public function checkout(Business $business, BusinessUser $actor, array $input, ?array $proof = null): SubscriptionPayment
    {
        abort_unless(app(SubscriptionBillingAccess::class)->allowed($business, $actor, 'create'), 403);
        return $this->create($business, $actor, $input, $proof);
    }

    public function record(Business $business, AuthorityUser $actor, array $input): SubscriptionPayment
    {
        abort_unless($this->canReview($actor, 'create'), 403);
        Validator::make($input, ['received_confirmed' => 'required|accepted'])->validate();
        return DB::transaction(function () use ($business, $actor, $input) {
            $payment = $this->create($business, $actor, $input);
            if ($payment->kind === 'free' || $payment->status === 'paid') return $payment;
            if ($payment->kind !== 'manual') $this->fail('Choose a manual method to record an authority payment.', 'অথরিটি পেমেন্ট রেকর্ড করতে ম্যানুয়াল মাধ্যম নির্বাচন করুন।');
            return $this->approve($payment, $actor, (string) ($input['review_note'] ?? t('Payment recorded by authority.', 'অথরিটি পেমেন্ট রেকর্ড করেছেন।')), false, 'create');
        });
    }

    private function create(Business $business, BusinessUser|AuthorityUser $actor, array $input, ?array $proof = null): SubscriptionPayment
    {
        $data = Validator::make($input, [
            'plan_id' => 'required|integer|min:1', 'payment_method_id' => 'nullable|integer|min:1',
            'request_key' => 'required|uuid', 'payment_reference' => 'nullable|string|max:150',
            'payer_note' => 'nullable|string|max:1000', 'payer_name' => 'nullable|string|max:255',
            'payer_email' => 'nullable|email|max:255', 'payer_phone' => 'nullable|string|max:40',
            'payer_address' => 'nullable|string|max:2000', 'payer_city' => 'nullable|string|max:150', 'payer_country' => 'nullable|string|max:100',
        ])->validate();
        $data['payer_name'] = trim((string) ($data['payer_name'] ?? $business->name));
        $data['payer_email'] = trim((string) ($data['payer_email'] ?? ($actor instanceof BusinessUser ? $actor->email : $business->email)));
        $data['payer_phone'] = trim((string) ($data['payer_phone'] ?? $business->phone));
        $data['payer_address'] = trim((string) ($data['payer_address'] ?? $business->address));
        $data['payment_reference'] = trim((string) ($data['payment_reference'] ?? ''));
        $data['payment_method_id'] = !empty($data['payment_method_id']) ? (int) $data['payment_method_id'] : null;
        $hashInput = $data;
        unset($hashInput['request_key']);
        ksort($hashInput);
        $hash = hash('sha256', json_encode($hashInput, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($business, $actor, $data, $hash, $proof) {
            $business = Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $category = $business->category()->first();
            if (!$business->is_active || $business->approval_status !== 'Approved' || !$category || !$category->is_active || $category->approval_status !== 'Approved') {
                $this->fail('This business is not active for subscription purchases.', 'এই ব্যবসার সাবস্ক্রিপশন কেনা বর্তমানে চালু নেই।');
            }
            $existing = SubscriptionPayment::withTrashed()->where('business_id', $business->id)
                ->where('request_key', $data['request_key'])->lockForUpdate()->first();
            if ($existing) {
                if ($existing->deleted_at || !hash_equals($existing->request_hash, $hash)) $this->fail('This request was already used for different payment details.', 'এই রিকোয়েস্টটি অন্য পেমেন্ট তথ্যের জন্য ব্যবহৃত হয়েছে।');
                return $existing;
            }
            $plan = SubscriptionPlan::where('business_category_id', $business->category_id)->where('is_active', true)
                ->where('approval_status', 'Approved')->lockForUpdate()->find($data['plan_id']);
            if (!$plan) $this->fail('Choose an active plan for this business category.', 'এই ব্যবসার ক্যাটাগরির সক্রিয় প্ল্যান নির্বাচন করুন।');
            $current = $this->current($business);
            if ($current && (int) $current->plan_id === (int) $plan->id && !$current->ends_at) $this->fail('This plan is already active without an expiry date.', 'এই প্ল্যানটি মেয়াদসীমা ছাড়া ইতিমধ্যে সক্রিয় আছে।');
            $amount = round((float) $plan->price, 2);
            $currency = strtoupper((string) $plan->currency);
            if ($amount < 0 || !preg_match('/^[A-Z]{3}$/D', $currency)) $this->fail('The selected plan has invalid billing details.', 'নির্বাচিত প্ল্যানের বিলিং তথ্য সঠিক নয়।');
            $method = $amount > 0 ? AuthorityPaymentMethod::find($data['payment_method_id']) : null;
            if ($method?->type === 'sslcommerz' && app()->environment('production') && !empty($method->credentials['sandbox'])) {
                $this->fail('Sandbox payments cannot activate production subscriptions. Choose an authority live payment method.', 'পরীক্ষামূলক পেমেন্ট দিয়ে লাইভ সাবস্ক্রিপশন সক্রিয় করা যাবে না। অথরিটির লাইভ পেমেন্ট মাধ্যম নির্বাচন করুন।');
            }
            if ($amount > 0 && (!$method || !$method->isReady() || strtoupper($method->currency) !== $currency)) $this->fail('Choose an available payment method in the plan currency.', 'প্ল্যানের মুদ্রায় চালু পেমেন্ট মাধ্যম নির্বাচন করুন।');
            $kind = $amount > 0 ? $method->type : 'free';
            if ($kind === 'manual' && $data['payment_reference'] === '') $this->fail('Enter the transfer or deposit reference.', 'ট্রান্সফার বা জমার রেফারেন্স লিখুন।');
            if ($kind === 'sslcommerz') {
                if ($currency !== 'BDT' || $amount < 1) $this->fail('SSLCommerz requires a BDT amount of at least 1.00.', 'SSLCommerz-এর জন্য কমপক্ষে ১.০০ টাকা প্রয়োজন।');
                Validator::make($data, ['payer_name' => 'required|string', 'payer_email' => 'required|email', 'payer_city' => 'required|string', 'payer_country' => 'required|string',
                    'payer_phone' => ['required', 'regex:/^[+0-9][0-9 ()-]{8,24}$/D']])->validate();
            }
            $referenceHash = $kind === 'manual' ? hash('sha256', $method->id.':'.mb_strtolower($data['payment_reference'])) : null;
            if ($referenceHash && SubscriptionPayment::withTrashed()->where('method_reference_hash', $referenceHash)->exists()) {
                $this->fail('This payment reference has already been submitted. Open the existing payment.', 'এই পেমেন্ট রেফারেন্স আগেই জমা দেওয়া হয়েছে। আগের পেমেন্টটি খুলুন।');
            }
            $payment = SubscriptionPayment::create([
                'business_id' => $business->id, 'plan_id' => $plan->id, 'payment_method_id' => $method?->id,
                'method_snapshot' => $method ? $method->only(['name', 'name_bn', 'type', 'currency', 'account_name', 'account_number', 'instructions'])
                    + ['sandbox' => $kind === 'sslcommerz' && !empty($method->credentials['sandbox'])] : null,
                'reference' => 'SUB'.Str::upper(Str::random(24)), 'request_key' => $data['request_key'], 'request_hash' => $hash,
                'kind' => $kind, 'status' => 'pending', 'plan_name' => $plan->name, 'amount' => $amount,
                'currency' => $currency, 'billing_cycle' => $plan->billing_cycle, 'billing_interval' => $plan->billing_interval,
                'is_basic_plan' => str_ends_with($plan->slug, '-basic') && $amount === 0.0,
                'requested_by' => $actor->id, 'requested_actor' => $actor instanceof BusinessUser ? 'business_admin' : 'authority',
                'payment_reference' => $kind === 'manual' ? $data['payment_reference'] : null, 'method_reference_hash' => $referenceHash,
                'payer_note' => $data['payer_note'] ?? null, 'payer_name' => $data['payer_name'],
                'payer_email' => $data['payer_email'] ?: null, 'payer_phone' => $data['payer_phone'] ?: null,
                'payer_address' => $data['payer_address'] ?: null, 'proof_path' => $proof['path'] ?? null,
                'payer_city' => $data['payer_city'] ?? null, 'payer_country' => $data['payer_country'] ?? null,
                'proof_name' => $proof['name'] ?? null, 'gateway_credentials' => $kind === 'sslcommerz' ? $method->credentials : null,
                'approval_status' => 'Approved', 'business_date' => now()->toDateString(),
            ]);
            if ($kind === 'free') $this->activateLocked($business, $payment);
            return $payment->fresh();
        });
    }

    public function approve(SubscriptionPayment $payment, AuthorityUser $actor, string $note, bool $acceptReviewed = false, string $action = 'update'): SubscriptionPayment
    {
        abort_unless($this->canReview($actor, $action), 403);
        return DB::transaction(function () use ($payment, $actor, $note, $acceptReviewed) {
            $business = Business::whereKey($payment->business_id)->lockForUpdate()->firstOrFail();
            $payment = SubscriptionPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'paid') return $payment;
            $manual = $payment->kind === 'manual' && $payment->status === 'pending';
            $reviewed = $payment->kind === 'sslcommerz' && $payment->status === 'review' && $payment->gateway_validated_at && $acceptReviewed;
            if (!$manual && !$reviewed) $this->fail('Only a pending manual payment or an explicitly reviewed verified payment can be approved.', 'অপেক্ষমাণ ম্যানুয়াল পেমেন্ট অথবা নিশ্চিতভাবে যাচাই করা পেমেন্ট অনুমোদন করা যাবে।');
            if ($reviewed && trim($note) === '') $this->fail('Explain the result of your payment review.', 'পেমেন্ট যাচাইয়ের ফল লিখুন।');
            $payment->fill(['reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => trim($note) ?: null]);
            $this->activateLocked($business, $payment);
            return $payment->fresh();
        });
    }

    public function reject(SubscriptionPayment $payment, AuthorityUser $actor, string $note): SubscriptionPayment
    {
        abort_unless($this->canReview($actor), 403);
        if (trim($note) === '') $this->fail('A rejection reason is required.', 'প্রত্যাখ্যানের কারণ প্রয়োজন।');
        return DB::transaction(function () use ($payment, $actor, $note) {
            Business::whereKey($payment->business_id)->lockForUpdate()->firstOrFail();
            $payment = SubscriptionPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'rejected') return $payment;
            if ($payment->kind !== 'manual' || $payment->status !== 'pending') $this->fail('Only an unconfirmed manual payment can be rejected.', 'শুধু অনিশ্চিত ম্যানুয়াল পেমেন্ট প্রত্যাখ্যান করা যাবে।');
            $payment->update(['status' => 'rejected', 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => trim($note)]);
            return $payment;
        });
    }

    /** Caller holds the business and payment locks. The gateway has already validated every payment fact. */
    public function receiveVerified(SubscriptionPayment $payment, array $verified): SubscriptionPayment
    {
        return DB::transaction(function () use ($payment, $verified) {
            $business = Business::whereKey($payment->business_id)->lockForUpdate()->firstOrFail();
            $payment = SubscriptionPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'paid') return $payment;
            if ($payment->kind !== 'sslcommerz') $this->fail('This is not a gateway payment.', 'এটি গেটওয়ে পেমেন্ট নয়।');
            $payment->fill(['gateway_validation_id' => $verified['val_id'], 'gateway_validated_at' => now(),
                'gateway_bank_reference' => $verified['bank_tran_id'] ?? null, 'gateway_risk_level' => (int) $verified['risk_level'],
                'gateway_net_amount' => isset($verified['store_amount']) && is_numeric($verified['store_amount']) ? round((float) $verified['store_amount'], 2) : null,
                'paid_at' => $payment->paid_at ?? now()]);
            if ((int) $verified['risk_level'] !== 0) {
                $payment->fill(['status' => 'review', 'review_note' => t('The gateway marked this payment for merchant review.', 'গেটওয়ে এই পেমেন্টটি মার্চেন্ট যাচাইয়ের জন্য চিহ্নিত করেছে।')])->save();
                return $payment;
            }
            try {
                $this->activateLocked($business, $payment);
            } catch (ValidationException $exception) {
                $payment->fill(['status' => 'review', 'review_note' => collect($exception->errors())->flatten()->first()])->save();
            }
            return $payment->fresh();
        });
    }

    private function activateLocked(Business $business, SubscriptionPayment $payment): void
    {
        if ($payment->status === 'paid' && $payment->subscription_id) return;
        if ($payment->kind === 'sslcommerz' && app()->environment('production')
            && (!empty($payment->gateway_credentials['sandbox']) || !empty($payment->method_snapshot['sandbox']))) {
            $this->fail('Sandbox payments cannot activate production subscriptions. Authority must review this test payment.', 'পরীক্ষামূলক পেমেন্ট দিয়ে লাইভ সাবস্ক্রিপশন সক্রিয় করা যাবে না। এই পরীক্ষামূলক পেমেন্ট অথরিটিকে যাচাই করতে হবে।');
        }
        $category = $business->category()->first();
        $plan = SubscriptionPlan::whereKey($payment->plan_id)->where('business_category_id', $business->category_id)
            ->where('is_active', true)->where('approval_status', 'Approved')->lockForUpdate()->first();
        if (!$plan || !$business->is_active || $business->approval_status !== 'Approved' || !$category || !$category->is_active || $category->approval_status !== 'Approved') {
            $this->fail('Payment needs authority review because the business or plan is no longer eligible.', 'ব্যবসা বা প্ল্যান এখন কার্যকর না থাকায় অথরিটির যাচাই প্রয়োজন।');
        }
        $current = $this->current($business);
        if ($current && (int) $current->plan_id === (int) $payment->plan_id && !$current->ends_at) $this->fail('This plan already has unlimited validity. Review this payment before activation.', 'এই প্ল্যানের মেয়াদসীমা নেই। সক্রিয় করার আগে পেমেন্টটি যাচাই করুন।');
        $starts = now();
        $base = $current && (int) $current->plan_id === (int) $payment->plan_id && $current->ends_at?->gt($starts) ? $current->ends_at->copy() : $starts->copy();
        $ends = $payment->is_basic_plan ? null : ($payment->billing_cycle === 'Yearly'
            ? $base->addYearsNoOverflow((int) $payment->billing_interval)
            : $base->addMonthsNoOverflow((int) $payment->billing_interval));
        if ($ends && $ends->year > 2037 && DB::getDriverName() === 'mysql') $this->fail('Use a shorter billing interval for this plan.', 'এই প্ল্যানের জন্য কম মেয়াদের বিলিং সময় নির্বাচন করুন।');
        BusinessSubscription::where('business_id', $business->id)->where('subscription_status', 'active')
            ->update(['subscription_status' => 'canceled', 'canceled_at' => $starts, 'is_active' => false]);
        $subscription = BusinessSubscription::create(['business_id' => $business->id, 'plan_id' => $payment->plan_id,
            'subscription_status' => 'active', 'starts_at' => $starts, 'ends_at' => $ends, 'auto_renew' => false,
            'external_reference' => $payment->reference, 'notes' => t('Activated from confirmed subscription payment.', 'নিশ্চিত সাবস্ক্রিপশন পেমেন্ট থেকে সক্রিয় হয়েছে।'),
            'is_active' => true, 'approval_status' => 'Approved']);
        $payment->fill(['subscription_id' => $subscription->id, 'status' => 'paid', 'paid_at' => $payment->paid_at ?? $starts,
            'activated_at' => $starts, 'period_starts_at' => $starts, 'period_ends_at' => $ends,
            'gateway_credentials' => null, 'gateway_url' => null, 'business_date' => ($payment->paid_at ?? $starts)->toDateString()])->save();
    }

    private function fail(string $english, string $bangla): never
    {
        throw ValidationException::withMessages(['payment' => t($english, $bangla)]);
    }
}

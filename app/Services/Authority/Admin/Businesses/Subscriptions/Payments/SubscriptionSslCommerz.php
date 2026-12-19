<?php

namespace App\Services\Authority\Admin\Businesses\Subscriptions\Payments;

use App\Models\Business;
use App\Models\Authority\Admin\Businesses\Subscriptions\Payments\SubscriptionPayment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Authority merchant credentials only; tenant storefront payment credentials are never used. */
final class SubscriptionSslCommerz
{
    public function __construct(private SubscriptionBillingService $billing) {}

    public function start(SubscriptionPayment $payment): string
    {
        [$payment, $reuse] = DB::transaction(function () use ($payment) {
            Business::whereKey($payment->business_id)->lockForUpdate()->firstOrFail();
            $payment = SubscriptionPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->kind !== 'sslcommerz' || $payment->status !== 'pending') $this->fail('This payment cannot start online checkout.', 'এই পেমেন্টের অনলাইন চেকআউট চালু করা যাবে না।');
            if (app()->environment('production')
                && (!empty($payment->gateway_credentials['sandbox']) || !empty($payment->method_snapshot['sandbox']))) {
                $this->fail('Sandbox checkout is unavailable for production subscriptions. Choose an authority live payment method.', 'লাইভ সাবস্ক্রিপশনের জন্য পরীক্ষামূলক চেকআউট ব্যবহার করা যাবে না। অথরিটির লাইভ পেমেন্ট মাধ্যম নির্বাচন করুন।');
            }
            if ($payment->gateway_status === 'ready' && $this->safeUrl($payment->gateway_url)) return [$payment, true];
            if ($payment->gateway_status !== 'not_started') $this->fail('The gateway session is awaiting confirmation. Ask authority to verify before paying again.', 'গেটওয়ে সেশন নিশ্চিত হওয়ার অপেক্ষায় আছে। আবার পেমেন্টের আগে অথরিটিকে যাচাই করতে বলুন।');
            $this->credentials($payment);
            $payment->update(['gateway_status' => 'starting', 'gateway_started_at' => now()]);
            return [$payment, false];
        });
        if ($reuse) return $payment->gateway_url;
        $credentials = $this->credentials($payment);
        $callback = route('authority.subscription.gateway.callback');
        try {
            $response = Http::asForm()->withoutRedirecting()->connectTimeout(5)->timeout(20)->post($this->base($credentials).'/gwprocess/v4/api.php', [
                'store_id' => $credentials['store_id'], 'store_passwd' => $credentials['store_password'],
                'total_amount' => number_format((float) $payment->amount, 2, '.', ''), 'currency' => $payment->currency,
                'tran_id' => $payment->reference, 'success_url' => $callback, 'fail_url' => $callback,
                'cancel_url' => $callback, 'ipn_url' => $callback.'?notification=1',
                'cus_name' => $payment->payer_name, 'cus_email' => $payment->payer_email, 'cus_phone' => $payment->payer_phone,
                'cus_add1' => $payment->payer_address ?: $payment->business->address ?: $payment->business->name,
                'cus_city' => $payment->payer_city, 'cus_country' => $payment->payer_country, 'shipping_method' => 'NO', 'num_of_item' => 1,
                'product_name' => $payment->plan_name, 'product_category' => 'Subscription', 'product_profile' => 'non-physical-goods',
            ]);
        } catch (ConnectionException) {
            $this->startResult($payment, ['gateway_status' => 'uncertain']);
            $this->fail('The gateway did not confirm the checkout session. Ask authority to verify its status before retrying.', 'গেটওয়ে চেকআউট সেশন নিশ্চিত করেনি। আবার চেষ্টা করার আগে অথরিটিকে অবস্থা যাচাই করতে বলুন।');
        }
        $data = $response->json();
        $url = is_array($data) ? ($data['GatewayPageURL'] ?? null) : null;
        if (!$response->successful() || !is_array($data) || ($data['status'] ?? null) !== 'SUCCESS' || !$this->safeUrl($url)) {
            // A malformed/ambiguous success never permits another charge attempt automatically.
            $definiteFailure = is_array($data) && ($data['status'] ?? null) === 'FAILED';
            $this->startResult($payment, ['gateway_status' => $definiteFailure ? 'failed' : 'uncertain']
                + ($definiteFailure ? ['status' => 'failed'] : []));
            $this->fail('Online checkout could not be started. Review this payment before creating another payment.', 'অনলাইন চেকআউট চালু হয়নি। নতুন পেমেন্ট তৈরির আগে এই পেমেন্টটি যাচাই করুন।');
        }
        $this->startResult($payment, ['gateway_status' => 'ready', 'gateway_url' => $url,
            'gateway_session_key' => is_string($data['sessionkey'] ?? null) ? mb_substr($data['sessionkey'], 0, 255) : null]);
        return $url;
    }

    private function startResult(SubscriptionPayment $payment, array $values): void
    {
        DB::transaction(function () use ($payment, $values): void {
            Business::whereKey($payment->business_id)->lockForUpdate()->firstOrFail();
            $fresh = SubscriptionPayment::lockForUpdate()->findOrFail($payment->id);
            if ($fresh->status === 'pending' && $fresh->gateway_status === 'starting') $fresh->update($values);
        });
    }

    public function confirm(SubscriptionPayment $payment, string $validationId): bool
    {
        $payment = $payment->fresh();
        if ($payment->kind !== 'sslcommerz' || $validationId === '' || strlen($validationId) > 255) return false;
        if ($payment->status === 'paid') return hash_equals((string) $payment->gateway_validation_id, $validationId);
        $credentials = $this->credentials($payment);
        try {
            $response = Http::withoutRedirecting()->connectTimeout(5)->timeout(20)->get($this->base($credentials).'/validator/api/validationserverAPI.php', [
                'val_id' => $validationId, 'store_id' => $credentials['store_id'], 'store_passwd' => $credentials['store_password'],
                'format' => 'json', 'v' => '1',
            ]);
        } catch (ConnectionException) {
            return false;
        }
        $data = $response->json();
        if (!$response->successful() || !is_array($data) || !in_array($data['status'] ?? null, ['VALID', 'VALIDATED'], true)
            || ($data['tran_id'] ?? null) !== $payment->reference || ($data['val_id'] ?? null) !== $validationId
            || ($data['currency_type'] ?? null) !== $payment->currency || ($data['currency'] ?? null) !== $payment->currency
            || !$this->sameAmount($data['currency_amount'] ?? null, $payment->amount)
            || !$this->sameAmount($data['amount'] ?? null, $payment->amount)
            || !array_key_exists('risk_level', $data) || !in_array((string) $data['risk_level'], ['0', '1'], true)
            || (isset($data['store_id']) && (string) $data['store_id'] !== (string) $credentials['store_id'])) return false;
        if (SubscriptionPayment::withTrashed()->where('gateway_validation_id', $validationId)->where('id', '!=', $payment->id)->exists()) return false;
        $this->billing->receiveVerified($payment, $data);
        return true;
    }

    /** A missed callback is recovered through merchant transaction inquiry, then full validation. */
    public function verify(SubscriptionPayment $payment): bool
    {
        $payment = $payment->fresh();
        if ($payment->kind !== 'sslcommerz') return false;
        if ($payment->status === 'paid') return true;
        if ($payment->gateway_validation_id) return $this->confirm($payment, $payment->gateway_validation_id);
        $credentials = $this->credentials($payment);
        try {
            $response = Http::withoutRedirecting()->connectTimeout(5)->timeout(20)->get($this->base($credentials).'/validator/api/merchantTransIDvalidationAPI.php', [
                'tran_id' => $payment->reference, 'store_id' => $credentials['store_id'], 'store_passwd' => $credentials['store_password'], 'format' => 'json',
            ]);
        } catch (ConnectionException) {
            return false;
        }
        $records = $response->json('element');
        if (!$response->successful() || !is_array($records)) return false;
        foreach ($records as $record) {
            if (is_array($record) && ($record['tran_id'] ?? null) === $payment->reference
                && in_array($record['status'] ?? null, ['VALID', 'VALIDATED'], true)
                && is_string($record['val_id'] ?? null) && $this->confirm($payment, $record['val_id'])) return true;
        }
        return false;
    }

    private function credentials(SubscriptionPayment $payment): array
    {
        $credentials = $payment->gateway_credentials;
        if (!is_array($credentials) || empty($credentials['store_id']) || empty($credentials['store_password'])) {
            $this->fail('Authority payment credentials are unavailable for this payment.', 'এই পেমেন্টের জন্য অথরিটির গেটওয়ে তথ্য পাওয়া যাচ্ছে না।');
        }
        return $credentials;
    }

    private function base(array $credentials): string
    {
        return !empty($credentials['sandbox']) ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
    }

    private function safeUrl(mixed $url): bool
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) return false;
        $parts = parse_url($url);
        return is_array($parts) && ($parts['scheme'] ?? null) === 'https'
            && !isset($parts['user']) && !isset($parts['pass']) && (!isset($parts['port']) || (int) $parts['port'] === 443)
            && in_array($parts['host'] ?? null, ['sandbox.sslcommerz.com', 'securepay.sslcommerz.com'], true);
    }

    private function sameAmount(mixed $value, mixed $expected): bool
    {
        return is_numeric($value) && is_finite((float) $value) && (int) round((float) $value * 100) === (int) round((float) $expected * 100);
    }

    private function fail(string $english, string $bangla): never
    {
        throw ValidationException::withMessages(['payment' => t($english, $bangla)]);
    }
}

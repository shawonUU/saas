<?php

namespace App\Http\Controllers\Public\Business\Admin\Settings\Subscription;

use App\Http\Controllers\Controller;
use App\Models\Authority\Admin\Businesses\Subscriptions\Payments\SubscriptionPayment;
use App\Services\Authority\Admin\Businesses\Subscriptions\Payments\{SubscriptionBillingService, SubscriptionSslCommerz};
use App\Services\Public\Business\Admin\Settings\Subscription\SubscriptionBillingAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

final class SubscriptionController extends Controller
{
    public function index(Request $request, SubscriptionBillingAccess $access, SubscriptionBillingService $billing)
    {
        $view = $access->check($request);
        $view['title'] = t('Subscription', 'সাবস্ক্রিপশন');
        $view['currentSubscription'] = $billing->current($view['business']);
        $view['plans'] = $billing->plans($view['business']);
        $view['methods'] = $billing->methods();
        $view['payments'] = SubscriptionPayment::with(['plan', 'method'])->where('business_id', $view['business']->id)->latest('id')->paginate(15);
        $view['canManage'] = $access->allowed($view['business'], $view['user'], 'create');
        return view('public.business.admin.settings.subscription.index', $view);
    }

    public function checkout(Request $request, SubscriptionBillingAccess $access, SubscriptionBillingService $billing, SubscriptionSslCommerz $gateway)
    {
        $view = $access->check($request, 'create');
        $request->validate(['proof' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:5120']);
        $proof = null;
        if ($request->hasFile('proof')) {
            $proof = ['path' => $request->file('proof')->store('subscription-proofs/'.$view['business']->id, 'local'),
                'name' => mb_substr(basename($request->file('proof')->getClientOriginalName()), 0, 150)];
            if (!$proof['path']) throw \Illuminate\Validation\ValidationException::withMessages(['proof' => t('The payment proof could not be saved.', 'পেমেন্টের প্রমাণ সংরক্ষণ করা যায়নি।')]);
        }
        try {
            $payment = $billing->checkout($view['business'], $view['user'], $request->all(), $proof);
        } catch (\Throwable $exception) {
            if ($proof) Storage::disk('local')->delete($proof['path']);
            throw $exception;
        }
        if ($proof && $payment->proof_path !== $proof['path']) Storage::disk('local')->delete($proof['path']);
        // Checkout is durable before any provider call. A failed/ambiguous session remains reviewable.
        if ($payment->kind === 'sslcommerz' && $payment->status === 'pending' && in_array($payment->gateway_status, ['not_started', 'ready'], true)) {
            try { return redirect()->away($gateway->start($payment)); }
            catch (\Illuminate\Validation\ValidationException $exception) {
                return redirect()->route('business.admin.settings.subscription.show', ['payment' => $payment->id])->withErrors($exception->errors());
            }
        }
        return redirect()->route('business.admin.settings.subscription.show', ['payment' => $payment->id])->with('success',
            $payment->status === 'paid' ? t('Subscription activated.', 'সাবস্ক্রিপশন সক্রিয় হয়েছে।') : t('Payment submitted for authority confirmation.', 'পেমেন্ট অথরিটির নিশ্চিতকরণের জন্য জমা হয়েছে।'));
    }

    public function show(Request $request, string $business, int $payment, SubscriptionBillingAccess $access)
    {
        $view = $access->check($request);
        $view['payment'] = SubscriptionPayment::with(['business', 'plan', 'method', 'subscription'])
            ->where('business_id', $view['business']->id)->findOrFail($payment);
        $view['title'] = t('Subscription Payment', 'সাবস্ক্রিপশন পেমেন্ট');
        $view['canManage'] = $access->allowed($view['business'], $view['user'], 'create');
        $view['proofUrl'] = $view['payment']->proof_path ? route('business.admin.settings.subscription.proof', ['payment' => $payment]) : null;
        $view['canRetryGateway'] = $view['canManage'] && $view['payment']->kind === 'sslcommerz' && $view['payment']->status === 'pending'
            && in_array($view['payment']->gateway_status, ['not_started', 'ready'], true);
        return response()->view('public.business.admin.settings.subscription.show', $view)->header('Cache-Control', 'private, no-store');
    }

    public function gateway(Request $request, string $business, int $payment, SubscriptionBillingAccess $access, SubscriptionSslCommerz $gateway)
    {
        $view = $access->check($request, 'create');
        $record = SubscriptionPayment::where('business_id', $view['business']->id)->findOrFail($payment);
        return redirect()->away($gateway->start($record));
    }

    public function proof(Request $request, string $business, int $payment, SubscriptionBillingAccess $access)
    {
        $view = $access->check($request);
        $record = SubscriptionPayment::where('business_id', $view['business']->id)->findOrFail($payment);
        return self::downloadProof($record);
    }

    public static function downloadProof(SubscriptionPayment $payment)
    {
        abort_unless($payment->proof_path && str_starts_with($payment->proof_path, 'subscription-proofs/'.$payment->business_id.'/')
            && !str_contains($payment->proof_path, '..') && Storage::disk('local')->exists($payment->proof_path), 404);
        $name = preg_replace('/[^\pL\pN._ -]/u', '_', basename($payment->proof_name ?: 'payment-proof')) ?: 'payment-proof';
        return Storage::disk('local')->download($payment->proof_path, $name, ['Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}

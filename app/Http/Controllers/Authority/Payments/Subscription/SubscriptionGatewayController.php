<?php

namespace App\Http\Controllers\Authority\Payments\Subscription;

use App\Http\Controllers\Controller;
use App\Models\Authority\Admin\Businesses\Subscriptions\Payments\SubscriptionPayment;
use App\Services\Authority\Admin\Businesses\Subscriptions\Payments\SubscriptionSslCommerz;
use Illuminate\Http\Request;

final class SubscriptionGatewayController extends Controller
{
    public function callback(Request $request, SubscriptionSslCommerz $gateway)
    {
        $data = $request->validate(['tran_id' => 'required|string|max:30', 'val_id' => 'nullable|string|max:255']);
        $payment = SubscriptionPayment::with('business')->where('reference', $data['tran_id'])->where('kind', 'sslcommerz')->firstOrFail();
        // Browser/IPN status, amount and signatures never change a payment by themselves.
        $confirmed = filled($data['val_id'] ?? null) ? $gateway->confirm($payment, $data['val_id']) : false;
        if ($request->boolean('notification') || $request->expectsJson()) return response()->json(['confirmed' => $confirmed]);
        return redirect()->route('business.admin.settings.subscription.show', ['business' => $payment->business->domain, 'payment' => $payment->id])
            ->with($confirmed ? 'success' : 'warning', $confirmed
                ? t('Payment verification completed. Review your subscription status.', 'পেমেন্ট যাচাই সম্পন্ন। সাবস্ক্রিপশনের অবস্থা দেখুন।')
                : t('Payment confirmation is pending. Check the payment before trying again.', 'পেমেন্ট নিশ্চিত হওয়ার অপেক্ষায় আছে। আবার চেষ্টা করার আগে পেমেন্টের অবস্থা দেখুন।'));
    }
}

@extends('public.business.admin.layout')
@section('content')
<div class="ret-page subscription-ui">
    @include('public.business.admin.retail._styles')
    @include('portals.partials.subscription-billing-styles')
    @include('public.business.admin.sidebar')<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
    <main class="workspace-content">
        <div class="su-heading"><div><h1>{{ t('Subscription payment','সাবস্ক্রিপশন পেমেন্ট') }}</h1><p>{{ $payment->reference }}</p></div><a class="su-button secondary" href="{{ route('business.admin.settings.subscription.index') }}">{{ t('Back to subscriptions','সাবস্ক্রিপশনে ফিরুন') }}</a></div>
        @if(session('success'))<div class="su-success" role="status">{{ session('success') }}</div>@endif
        @if(session('warning'))<div class="su-note warning" role="status">{{ session('warning') }}</div>@endif
        @if($errors->any())<div class="su-error" role="alert">{{ $errors->first() }}</div>@endif
        @php($paymentMethod = $payment->method_snapshot ?? $payment->method?->only(['name','name_bn','account_name','account_number','instructions']) ?? [])
        <div class="su-details-grid"><div>
            <section class="su-card">
                <div class="su-card-head"><h2>{{ $payment->plan_name }}</h2>@include('portals.partials.subscription-payment-status')</div>
                @if($payment->status==='paid')
                    <div class="su-note success">{{ t('Payment verified. Your subscription has been updated.','পেমেন্ট যাচাই হয়েছে। আপনার সাবস্ক্রিপশন আপডেট হয়েছে।') }}</div>
                @elseif($payment->status==='pending' && $payment->kind==='manual')
                    <div class="su-note warning">{{ t('Your payment details are awaiting platform verification. You can track the result on this page.','আপনার পেমেন্টের তথ্য প্ল্যাটফর্মের যাচাইয়ের অপেক্ষায় আছে। এই পেজে যাচাইয়ের ফল দেখতে পারবেন।') }}</div>
                @elseif($payment->status==='review' || in_array($payment->gateway_status,['starting','uncertain'],true))
                    <div class="su-note warning">{{ t('Payment confirmation needs further verification. Keep this reference and wait for the result before making another payment.','পেমেন্ট নিশ্চিত করতে আরও যাচাই প্রয়োজন। এই রেফারেন্সটি রাখুন এবং নতুন পেমেন্ট করার আগে ফলাফলের জন্য অপেক্ষা করুন।') }}</div>
                @elseif($payment->status==='failed')
                    <div class="su-note warning">{{ t('This payment could not be confirmed. If money was deducted, contact the platform with this reference before paying again.','এই পেমেন্ট নিশ্চিত করা যায়নি। টাকা কেটে থাকলে আবার পেমেন্ট করার আগে এই রেফারেন্স দিয়ে প্ল্যাটফর্মে যোগাযোগ করুন।') }}</div>
                @elseif(in_array($payment->status,['cancelled','rejected'],true))
                    <div class="su-note">{{ t('This payment did not activate a subscription.','এই পেমেন্ট দিয়ে সাবস্ক্রিপশন সক্রিয় হয়নি।') }}</div>
                @endif
                <dl class="su-definition">
                    <div><dt>{{ t('Business','ব্যবসা') }}</dt><dd>{{ $business->name }}</dd></div>
                    <div><dt>{{ t('Reference','রেফারেন্স') }}</dt><dd>{{ $payment->reference }}</dd></div>
                    <div><dt>{{ t('Billing period','বিলিং সময়কাল') }}</dt><dd>@include('portals.partials.subscription-term',['cycle'=>$payment->billing_cycle,'interval'=>$payment->billing_interval,'unlimited'=>(bool)$payment->is_basic_plan])</dd></div>
                    <div><dt>{{ t('Payment method','পেমেন্ট পদ্ধতি') }}</dt><dd>{{ $payment->kind==='free' ? t('Free plan','ফ্রি প্ল্যান') : t($paymentMethod['name']??'', $paymentMethod['name_bn']??null) }}</dd></div>
                    @if($payment->kind==='manual' && !empty($paymentMethod['account_name']))<div><dt>{{ t('Receiving account','পেমেন্ট গ্রহণের অ্যাকাউন্ট') }}</dt><dd>{{ $paymentMethod['account_name'] }}</dd></div>@endif
                    @if($payment->kind==='manual' && !empty($paymentMethod['account_number']))<div><dt>{{ t('Account / mobile number','অ্যাকাউন্ট / মোবাইল নম্বর') }}</dt><dd>{{ $paymentMethod['account_number'] }}</dd></div>@endif
                    <div><dt>{{ t('Submitted','জমা দেওয়া হয়েছে') }}</dt><dd>{{ $payment->created_at?->format('d M Y, h:i A') }}</dd></div>
                    @if($payment->paid_at)<div><dt>{{ t('Payment verified','পেমেন্ট যাচাই') }}</dt><dd>{{ $payment->paid_at->format('d M Y, h:i A') }}</dd></div>@endif
                    @if($payment->period_starts_at)<div><dt>{{ t('Period starts','মেয়াদ শুরু') }}</dt><dd>{{ $payment->period_starts_at->format('d M Y') }}</dd></div>@endif
                    @if($payment->period_ends_at)<div><dt>{{ t('Period ends','মেয়াদ শেষ') }}</dt><dd>{{ $payment->period_ends_at->format('d M Y') }}</dd></div>@endif
                    @if($payment->payment_reference)<div><dt>{{ t('Transaction reference','ট্রানজেকশন রেফারেন্স') }}</dt><dd>{{ $payment->payment_reference }}</dd></div>@endif
                </dl>
                @if($payment->payer_note)<div class="su-note"><strong>{{ t('Your note','আপনার নোট') }}</strong><p class="su-pre">{{ $payment->payer_note }}</p></div>@endif
                @if($payment->review_note)<div class="su-note"><strong>{{ t('Review note','যাচাইয়ের মন্তব্য') }}</strong><p class="su-pre">{{ $payment->review_note }}</p></div>@endif
                @if($proofUrl)<a class="su-button secondary" href="{{ $proofUrl }}" target="_blank" rel="noopener">{{ t('View payment proof','পেমেন্টের প্রমাণ দেখুন') }}</a>@endif
            </section>
        </div><aside>
            <section class="su-card"><h2>{{ t('Payment summary','পেমেন্টের হিসাব') }}</h2><div class="su-summary-total"><span>{{ t('Amount','পরিমাণ') }}</span><strong>{{ $payment->currency }} {{ number_format((float)$payment->amount,2) }}</strong></div>
                <p class="su-subtle">{{ t('This payment is for your business subscription on the platform.','এই পেমেন্ট প্ল্যাটফর্মে আপনার ব্যবসার সাবস্ক্রিপশনের জন্য।') }}</p>
                @if($canManage && $canRetryGateway)
                    <form method="POST" action="{{ route('business.admin.settings.subscription.gateway',['payment'=>$payment->id]) }}" data-subscription-submit style="margin-top:18px">@csrf<button type="submit" class="su-button" style="width:100%">{{ t('Continue to SSLCommerz','SSLCommerz-এ এগিয়ে যান') }}</button></form>
                @endif
                @if($payment->kind==='sslcommerz' && $payment->status!=='paid')<a class="su-button secondary" style="margin-top:10px;width:100%" href="{{ route('business.admin.settings.subscription.show',['payment'=>$payment->id]) }}">{{ t('Refresh status','অবস্থা আবার দেখুন') }}</a>@endif
            </section>
        </aside></div>
    </main>
</div>
@include('portals.partials.subscription-billing-script')
@endsection

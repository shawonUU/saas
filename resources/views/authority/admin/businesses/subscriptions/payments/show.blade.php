@extends('authority.admin.layout')
@push('styles')@include('portals.partials.subscription-billing-styles')@endpush
@section('content')
<div class="subscription-ui">
    <div class="su-heading"><div><h1>{{ t('Subscription payment','সাবস্ক্রিপশন পেমেন্ট') }}</h1><p>{{ $payment->reference }}</p></div><a class="su-button secondary" href="{{ route('authority.admin.businesses.subscriptions.payments.index') }}">{{ t('Back to payments','পেমেন্টে ফিরুন') }}</a></div>
    @if(session('warning'))<div class="su-note warning" role="status">{{ session('warning') }}</div>@endif
    @php($paymentMethod = $payment->method_snapshot ?? $payment->method?->only(['name','name_bn','account_name','account_number','instructions']) ?? [])
    <div class="su-details-grid"><div>
        <section class="su-card">
            <div class="su-card-head"><h2>{{ $payment->business?->name??'—' }}</h2>@include('portals.partials.subscription-payment-status')</div>
            <dl class="su-definition">
                <div><dt>{{ t('Reference','রেফারেন্স') }}</dt><dd>{{ $payment->reference }}</dd></div>
                <div><dt>{{ t('Plan','প্ল্যান') }}</dt><dd>{{ $payment->plan_name }}</dd></div>
                <div><dt>{{ t('Billing period','বিলিং সময়কাল') }}</dt><dd>@include('portals.partials.subscription-term',['cycle'=>$payment->billing_cycle,'interval'=>$payment->billing_interval,'unlimited'=>(bool)$payment->is_basic_plan])</dd></div>
                <div><dt>{{ t('Payment method','পেমেন্ট পদ্ধতি') }}</dt><dd>{{ $payment->kind==='free' ? t('Free plan','ফ্রি প্ল্যান') : t($paymentMethod['name']??'', $paymentMethod['name_bn']??null) }}</dd></div>
                @if($payment->kind==='manual' && !empty($paymentMethod['account_name']))<div><dt>{{ t('Receiving account','পেমেন্ট গ্রহণের অ্যাকাউন্ট') }}</dt><dd>{{ $paymentMethod['account_name'] }}</dd></div>@endif
                @if($payment->kind==='manual' && !empty($paymentMethod['account_number']))<div><dt>{{ t('Account / mobile number','অ্যাকাউন্ট / মোবাইল নম্বর') }}</dt><dd>{{ $paymentMethod['account_number'] }}</dd></div>@endif
                @if($payment->payment_reference)<div><dt>{{ t('Transaction reference','ট্রানজেকশন রেফারেন্স') }}</dt><dd>{{ $payment->payment_reference }}</dd></div>@endif
                <div><dt>{{ t('Submitted','জমা দেওয়া হয়েছে') }}</dt><dd>{{ $payment->created_at?->format('d M Y, h:i A') }}</dd></div>
                @if($payment->paid_at)<div><dt>{{ t('Payment verified','পেমেন্ট যাচাই') }}</dt><dd>{{ $payment->paid_at->format('d M Y, h:i A') }}</dd></div>@endif
                @if($payment->activated_at)<div><dt>{{ t('Subscription updated','সাবস্ক্রিপশন আপডেট') }}</dt><dd>{{ $payment->activated_at->format('d M Y, h:i A') }}</dd></div>@endif
                @if($payment->period_starts_at)<div><dt>{{ t('Period starts','মেয়াদ শুরু') }}</dt><dd>{{ $payment->period_starts_at->format('d M Y') }}</dd></div>@endif
                @if($payment->period_ends_at)<div><dt>{{ t('Period ends','মেয়াদ শেষ') }}</dt><dd>{{ $payment->period_ends_at->format('d M Y') }}</dd></div>@endif
            </dl>
            @if($payment->payer_name || $payment->payer_email || $payment->payer_phone)<div class="su-review-separator"></div><h2>{{ t('Payer details','পেমেন্টকারীর তথ্য') }}</h2><dl class="su-definition">
                @if($payment->payer_name)<div><dt>{{ t('Name','নাম') }}</dt><dd>{{ $payment->payer_name }}</dd></div>@endif
                @if($payment->payer_email)<div><dt>{{ t('Email','ইমেইল') }}</dt><dd>{{ $payment->payer_email }}</dd></div>@endif
                @if($payment->payer_phone)<div><dt>{{ t('Phone','ফোন') }}</dt><dd>{{ $payment->payer_phone }}</dd></div>@endif
                @if($payment->payer_address)<div><dt>{{ t('Address','ঠিকানা') }}</dt><dd>{{ $payment->payer_address }}</dd></div>@endif
                @if($payment->payer_city || $payment->payer_country)<div><dt>{{ t('City / country','শহর / দেশ') }}</dt><dd>{{ implode(', ',array_filter([$payment->payer_city,$payment->payer_country])) }}</dd></div>@endif
            </dl>@endif
            @if($payment->payer_note)<div class="su-note"><strong>{{ t('Payment note','পেমেন্টের নোট') }}</strong><p class="su-pre">{{ $payment->payer_note }}</p></div>@endif
            @if($payment->review_note)<div class="su-note"><strong>{{ t('Review note','যাচাইয়ের মন্তব্য') }}</strong><p class="su-pre">{{ $payment->review_note }}</p></div>@endif
            @if($proofUrl)<a class="su-button secondary" href="{{ $proofUrl }}" target="_blank" rel="noopener">{{ t('View payment proof','পেমেন্টের প্রমাণ দেখুন') }}</a>@endif
        </section>
    </div><aside>
        <section class="su-card"><h2>{{ t('Payment summary','পেমেন্টের হিসাব') }}</h2><div class="su-summary-total"><span>{{ t('Amount','পরিমাণ') }}</span><strong>{{ $payment->currency }} {{ number_format((float)$payment->amount,2) }}</strong></div>
            @if($payment->kind==='sslcommerz' && $payment->gateway_net_amount!==null)<dl class="su-definition"><div><dt>{{ t('Gateway reported net','গেটওয়ে অনুযায়ী নিট পরিমাণ') }}</dt><dd>{{ $payment->currency }} {{ number_format((float)$payment->gateway_net_amount,2) }}</dd></div></dl>@endif
            @if($payment->status==='paid')<div class="su-note success">{{ t('Payment confirmed and subscription updated.','পেমেন্ট নিশ্চিত এবং সাবস্ক্রিপশন আপডেট হয়েছে।') }}</div>@endif
        </section>
        @if($canReview && $payment->kind==='manual' && $payment->status==='pending')
            <section class="su-card"><h2>{{ t('Verify received payment','গৃহীত পেমেন্ট যাচাই') }}</h2><p class="su-subtle">{{ t('Match the reference and full amount against the authority’s receiving account before approving.','অনুমোদনের আগে অথরিটির গ্রহণের অ্যাকাউন্টে রেফারেন্স ও সম্পূর্ণ টাকার পরিমাণ মিলিয়ে নিন।') }}</p>
                <form method="POST" action="{{ route('authority.admin.businesses.subscriptions.payments.approve',['payment'=>$payment->id]) }}" data-subscription-submit>
                    @csrf<label class="su-field"><span>{{ t('Verification note (optional)','যাচাইয়ের মন্তব্য (ঐচ্ছিক)') }}</span><textarea class="su-input" name="review_note" rows="3" maxlength="1000">{{ old('review_note') }}</textarea></label><button class="su-button" type="submit" style="width:100%">{{ t('Verify payment & activate','পেমেন্ট নিশ্চিত ও প্ল্যান সক্রিয় করুন') }}</button>
                </form>
                <details style="margin-top:18px"><summary class="su-subtle" style="cursor:pointer">{{ t('Reject this payment','পেমেন্ট প্রত্যাখ্যান করুন') }}</summary>
                    <form method="POST" action="{{ route('authority.admin.businesses.subscriptions.payments.reject',['payment'=>$payment->id]) }}" data-subscription-submit style="margin-top:14px">@csrf<label class="su-field"><span>{{ t('Reason','কারণ') }} *</span><textarea class="su-input" name="review_note" rows="3" maxlength="1000" required>{{ old('review_note') }}</textarea></label><button class="su-button danger" type="submit">{{ t('Reject payment','পেমেন্ট প্রত্যাখ্যান') }}</button></form>
                </details>
            </section>
        @endif
        @if($canReview && $payment->kind==='sslcommerz' && in_array($payment->status,['pending','review','failed'],true))
            <section class="su-card"><h2>{{ t('Gateway verification','গেটওয়ের যাচাই') }}</h2><p class="su-subtle">{{ t('Check the transaction with SSLCommerz. The plan activates only after a successful verification.','SSLCommerz-এ ট্রানজেকশন যাচাই করুন। সফল যাচাইয়ের পরই প্ল্যান সক্রিয় হবে।') }}</p>
                <form method="POST" action="{{ route('authority.admin.businesses.subscriptions.payments.verify',['payment'=>$payment->id]) }}" data-subscription-submit>@csrf<button class="su-button secondary" type="submit" style="width:100%">{{ t('Verify with SSLCommerz','SSLCommerz-এ যাচাই করুন') }}</button></form>
                @if($canApproveReviewed??false)
                    <div class="su-review-separator"></div><h2>{{ t('Accept reviewed payment','যাচাই করা পেমেন্ট গ্রহণ') }}</h2><p class="su-subtle">{{ t('The gateway flagged this payment for review. Accept it only after completing your review.','গেটওয়ে এই পেমেন্ট যাচাইয়ের জন্য চিহ্নিত করেছে। যাচাই সম্পন্ন করার পর গ্রহণ করুন।') }}</p>
                    <form method="POST" action="{{ route('authority.admin.businesses.subscriptions.payments.approve',['payment'=>$payment->id]) }}" data-subscription-submit>@csrf<label class="su-field"><span>{{ t('Review note','যাচাইয়ের মন্তব্য') }} *</span><textarea class="su-input" name="review_note" rows="3" maxlength="1000" required>{{ old('review_note') }}</textarea></label><label class="su-check"><input type="checkbox" name="accept_reviewed_payment" value="1" required><span>{{ t('I have reviewed and accept this verified gateway payment.','আমি গেটওয়ের যাচাইকৃত পেমেন্টটি পর্যালোচনা করে গ্রহণ করছি।') }}</span></label><button class="su-button" type="submit">{{ t('Accept payment & activate','পেমেন্ট গ্রহণ ও প্ল্যান সক্রিয় করুন') }}</button></form>
                @endif
            </section>
        @endif
    </aside></div>
</div>
@endsection
@push('scripts')@include('portals.partials.subscription-billing-script')@endpush

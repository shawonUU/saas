@extends('public.business.admin.layout')
@section('content')
<div class="ret-page subscription-ui">
    @include('public.business.admin.retail._styles')
    @include('portals.partials.subscription-billing-styles')
    @include('public.business.admin.sidebar')
    <div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
    <main class="workspace-content">
        <div class="su-heading"><div><h1>{{ t('Subscription','সাবস্ক্রিপশন') }}</h1><p>{{ t('Choose the plan that fits your business and keep track of your payments.','আপনার ব্যবসার উপযোগী প্ল্যান বেছে নিন এবং পেমেন্টের হিসাব দেখুন।') }}</p></div><a class="su-button secondary" href="#subscription-plans">{{ t('View plans','প্ল্যান দেখুন') }}</a></div>
        @if(session('success'))<div class="su-success" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="su-error" role="alert"><strong>{{ t('Please review the details.','তথ্যগুলো যাচাই করুন।') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <section class="su-card su-current">
            <div class="su-current-top"><div><span class="su-label">{{ t('Current subscription','বর্তমান সাবস্ক্রিপশন') }}</span><div class="su-plan-name">{{ $currentSubscription?->plan?->name ?? t('No active subscription','সক্রিয় সাবস্ক্রিপশন নেই') }}</div></div>
                @if($currentSubscription)<span class="su-pill good">{{ t('Active','সক্রিয়') }}</span>@else<span class="su-pill wait">{{ t('Choose a plan','একটি প্ল্যান বেছে নিন') }}</span>@endif
            </div>
            @if($currentSubscription)
                <div class="su-metrics">
                    <div><span class="su-label">{{ t('Started','শুরু') }}</span><strong>{{ $currentSubscription->starts_at?->format('d M Y') ?? '—' }}</strong></div>
                    <div><span class="su-label">{{ t('Valid until','মেয়াদ শেষ') }}</span><strong>{{ $currentSubscription->ends_at?->format('d M Y') ?? t('No expiry date','মেয়াদ নির্ধারিত নেই') }}</strong></div>
                    <div><span class="su-label">{{ t('Billing period','বিলিং সময়কাল') }}</span><strong>@if(!$currentSubscription->ends_at){{ t('No expiry date','মেয়াদ নির্ধারিত নেই') }}@else@include('portals.partials.subscription-term',['cycle'=>$currentSubscription->plan?->billing_cycle,'interval'=>$currentSubscription->plan?->billing_interval])@endif</strong></div>
                </div>
            @else
                <p class="su-subtle" style="margin:12px 0 0">{{ t('Select an available plan below. Your access updates after the payment is verified.','নিচে একটি প্ল্যান নির্বাচন করুন। পেমেন্ট যাচাই হলে আপনার অ্যাক্সেস আপডেট হবে।') }}</p>
            @endif
        </section>
        @unless($canManage)<div class="su-note">{{ t('You can view subscriptions and payment history. Contact the business owner or an administrator with subscription permission to purchase a plan.','আপনি সাবস্ক্রিপশন ও পেমেন্টের ইতিহাস দেখতে পারবেন। প্ল্যান কেনার জন্য ব্যবসার মালিক বা সাবস্ক্রিপশনের অনুমতি থাকা অ্যাডমিনের সাথে যোগাযোগ করুন।') }}</div>@endunless
        <div class="su-section-head" id="subscription-plans"><h2>{{ t('Available plans','উপলব্ধ প্ল্যান') }}</h2><span class="su-subtle">{{ t('Plans available for your business category','আপনার ব্যবসার ক্যাটাগরির জন্য উপলব্ধ প্ল্যান') }}</span></div>
        <div class="su-plan-grid">
            @forelse($plans as $plan)
                @php
                    $isCurrentPlan = (int) $currentSubscription?->plan_id === (int) $plan->id;
                    $isUnlimitedPlan = str_ends_with($plan->slug, '-basic') && (float) $plan->price === 0.0;
                    $planTerm = $isUnlimitedPlan ? t('No expiry date','মেয়াদ নির্ধারিত নেই') : trim(view('portals.partials.subscription-term', ['cycle' => $plan->billing_cycle, 'interval' => $plan->billing_interval])->render());
                    $features = is_array($plan->featureLabels ?? null) ? $plan->featureLabels : [];
                @endphp
                <article class="su-plan {{ $isCurrentPlan ? 'current' : '' }}">
                    <div class="su-plan-title"><h3>{{ $plan->name }}</h3>@if($isCurrentPlan)<span class="su-pill blue">{{ t('Current','বর্তমান') }}</span>@endif</div>
                    <div class="su-plan-price">@if((float)$plan->price > 0)<small>{{ $plan->currency }}</small> {{ number_format((float)$plan->price,2) }}@else{{ t('Free','ফ্রি') }}@endif</div>
                    <div class="su-subtle">@unless($isUnlimitedPlan){{ t('For','সময়কাল') }} @endunless{{ $planTerm }}</div>
                    @if($plan->description)<p class="su-plan-description">{{ $plan->description }}</p>@endif
                    @if($features)<ul class="su-features">@foreach(array_slice($features,0,6) as $feature)<li>{{ $feature }}</li>@endforeach</ul>@if(count($features)>6)<details class="su-plan-more"><summary>{{ t('More included features','আরও অন্তর্ভুক্ত ফিচার') }} ({{ count($features)-6 }})</summary><ul class="su-features">@foreach(array_slice($features,6) as $feature)<li>{{ $feature }}</li>@endforeach</ul></details>@endif @endif
                    @if($canManage)
                        <button type="button" class="su-button {{ $isCurrentPlan ? 'secondary' : '' }}" data-subscription-plan="{{ $plan->id }}" data-plan-name="{{ $plan->name }}" data-plan-price="{{ number_format((float)$plan->price,2,'.','') }}" data-plan-currency="{{ $plan->currency }}" data-plan-current="{{ $isCurrentPlan ? '1' : '0' }}" data-plan-term="{{ $planTerm }}" @disabled($isCurrentPlan && !$currentSubscription?->ends_at)>{{ $isCurrentPlan && !$currentSubscription?->ends_at ? t('Current plan','বর্তমান প্ল্যান') : ($isCurrentPlan ? t('Renew plan','প্ল্যান নবায়ন') : t('Choose plan','প্ল্যান নির্বাচন')) }}</button>
                    @endif
                </article>
            @empty
                <div class="su-plans-empty">{{ t('No plans are available for this business yet. Please contact the platform administrator.','এই ব্যবসার জন্য এখনও কোনো প্ল্যান নেই। প্ল্যাটফর্ম অ্যাডমিনের সাথে যোগাযোগ করুন।') }}</div>
            @endforelse
        </div>
        <section class="su-card" id="subscription-payments"><div class="su-card-head"><h2>{{ t('Payment history','পেমেন্টের ইতিহাস') }}</h2><span class="su-subtle">{{ t('Payments made to the platform','প্ল্যাটফর্মের জন্য করা পেমেন্ট') }}</span></div>
            <div class="su-table-wrap"><table class="su-table"><thead><tr><th>{{ t('Reference','রেফারেন্স') }}</th><th>{{ t('Plan','প্ল্যান') }}</th><th class="su-money">{{ t('Amount','পরিমাণ') }}</th><th>{{ t('Status','অবস্থা') }}</th><th>{{ t('Date','তারিখ') }}</th><th>{{ t('Details','বিস্তারিত') }}</th></tr></thead><tbody>
                @forelse($payments as $payment)<tr>
                    <td><a class="su-reference" href="{{ route('business.admin.settings.subscription.show',['payment'=>$payment->id]) }}">{{ $payment->reference }}</a></td>
                    <td class="su-wrap"><strong>{{ $payment->plan_name }}</strong><small>@include('portals.partials.subscription-term',['cycle'=>$payment->billing_cycle,'interval'=>$payment->billing_interval,'unlimited'=>(bool)$payment->is_basic_plan])</small></td>
                    <td class="su-money">{{ $payment->currency }} {{ number_format((float)$payment->amount,2) }}</td>
                    <td>@include('portals.partials.subscription-payment-status')</td><td>{{ $payment->created_at?->format('d M Y') }}<small>{{ $payment->created_at?->format('h:i A') }}</small></td>
                    <td><a class="su-button secondary small" href="{{ route('business.admin.settings.subscription.show',['payment'=>$payment->id]) }}">{{ t('View','দেখুন') }}</a></td>
                </tr>@empty<tr><td colspan="6" class="su-empty">{{ t('Your subscription payments will appear here.','আপনার সাবস্ক্রিপশন পেমেন্টগুলো এখানে দেখা যাবে।') }}</td></tr>@endforelse
            </tbody></table></div><div class="su-pagination">@include('public.business.admin.shared.list-ui.pagination',['paginator'=>$payments])</div>
        </section>
        @if($canManage)@include('public.business.admin.settings.subscription.partials.checkout-dialog')@endif
    </main>
</div>
@include('portals.partials.subscription-billing-script')
@endsection

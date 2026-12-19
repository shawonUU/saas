@extends('authority.admin.layout')
@push('styles')@include('portals.partials.subscription-billing-styles')@endpush
@section('content')
<div class="subscription-ui">
    <div class="su-heading"><div><h1>{{ t('Subscription payment methods','সাবস্ক্রিপশন পেমেন্ট পদ্ধতি') }}</h1><p>{{ t('Set up the platform accounts businesses use to pay for their subscriptions.','ব্যবসাগুলো সাবস্ক্রিপশনের টাকা যে প্ল্যাটফর্ম অ্যাকাউন্টে দেবে, সেগুলো সেট করুন।') }}</p></div>@if($canCreate)<a class="su-button" href="{{ route('authority.admin.businesses.subscriptions.payment-methods.create') }}">+ {{ t('Add payment method','পেমেন্ট পদ্ধতি যোগ করুন') }}</a>@endif</div>
    <section class="su-card">
        <div class="su-table-wrap"><table class="su-table"><thead><tr><th>{{ t('Method','পদ্ধতি') }}</th><th>{{ t('Type','ধরন') }}</th><th>{{ t('Receiving account','গ্রহণের অ্যাকাউন্ট') }}</th><th>{{ t('Currency','মুদ্রা') }}</th><th>{{ t('Status','অবস্থা') }}</th><th>{{ t('Actions','অ্যাকশন') }}</th></tr></thead><tbody>
        @forelse($records as $method)
            <tr><td class="su-wrap"><strong>{{ t($method->name,$method->name_bn) }}</strong></td><td>{{ $method->type==='sslcommerz' ? 'SSLCommerz' : t('Manual verification','ম্যানুয়াল যাচাই') }}</td><td class="su-wrap">@if($method->type==='manual'){{ $method->account_name ?: '—' }}@if($method->account_number)<small>{{ $method->account_number }}</small>@endif @else{{ t('Gateway settlement account','গেটওয়ের সেটেলমেন্ট অ্যাকাউন্ট') }}@endif</td><td>{{ $method->currency }}</td><td><span class="su-pill {{ $method->is_active ? 'good' : 'bad' }}">{{ $method->is_active ? t('Active','সক্রিয়') : t('Inactive','নিষ্ক্রিয়') }}</span></td><td>@if($canUpdate)<a class="su-button secondary small" href="{{ route('authority.admin.businesses.subscriptions.payment-methods.edit',['record'=>$method->id]) }}">{{ t('Edit','সম্পাদনা') }}</a>@endif</td></tr>
        @empty<tr><td colspan="6" class="su-empty">{{ t('Add a bank, mobile payment or SSLCommerz method to start accepting subscription payments.','সাবস্ক্রিপশন পেমেন্ট নেওয়ার জন্য ব্যাংক, মোবাইল পেমেন্ট বা SSLCommerz পদ্ধতি যোগ করুন।') }}</td></tr>@endforelse
        </tbody></table></div><div class="su-pagination">@include('authority.admin.partials.list-pagination',['paginator'=>$records])</div>
    </section>
</div>
@endsection

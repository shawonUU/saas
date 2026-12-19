@extends('authority.admin.layout')
@push('styles')@include('portals.partials.subscription-billing-styles')@endpush
@section('content')
<div class="subscription-ui">
    <div class="su-heading"><div><h1>{{ t('Subscription payments','সাবস্ক্রিপশন পেমেন্ট') }}</h1><p>{{ t('Review business payments and manage subscription activation.','ব্যবসার পেমেন্ট যাচাই করুন এবং সাবস্ক্রিপশন সক্রিয় করুন।') }}</p></div>@if($canCreate)<button class="su-button" type="button" data-aa-open="subscription-payment-record">+ {{ t('Record received payment','গৃহীত পেমেন্ট যুক্ত করুন') }}</button>@endif</div>
    <section class="su-card">
        <form method="GET" class="su-filter">
            <label class="su-field"><span>{{ t('Search','খুঁজুন') }}</span><input class="su-input" name="q" maxlength="150" value="{{ $filters['q']??'' }}" placeholder="{{ t('Reference, business or plan','রেফারেন্স, ব্যবসা বা প্ল্যান') }}"></label>
            <label class="su-field"><span>{{ t('Business','ব্যবসা') }}</span><select class="su-input" name="business_id"><option value="">{{ t('All businesses','সব ব্যবসা') }}</option>@foreach($businesses as $business)<option value="{{ $business->id }}" @selected((int)($filters['business_id']??0)===(int)$business->id)>{{ $business->name }}</option>@endforeach</select></label>
            <label class="su-field"><span>{{ t('Status','অবস্থা') }}</span><select class="su-input" name="status"><option value="">{{ t('All statuses','সব অবস্থা') }}</option>@foreach(['pending'=>t('Pending','অপেক্ষমাণ'),'review'=>t('Needs review','যাচাই প্রয়োজন'),'paid'=>t('Paid','পরিশোধিত'),'failed'=>t('Failed','ব্যর্থ'),'cancelled'=>t('Cancelled','বাতিল'),'rejected'=>t('Rejected','প্রত্যাখ্যাত')] as $key=>$label)<option value="{{ $key }}" @selected(($filters['status']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
            <div class="su-actions"><button class="su-button" type="submit">{{ t('Filter','ফিল্টার') }}</button><a class="su-button secondary" href="{{ route('authority.admin.businesses.subscriptions.payments.index') }}">{{ t('Reset','রিসেট') }}</a></div>
        </form>
        <div class="su-table-wrap"><table class="su-table"><thead><tr><th>{{ t('Reference','রেফারেন্স') }}</th><th>{{ t('Business / plan','ব্যবসা / প্ল্যান') }}</th><th class="su-money">{{ t('Amount','পরিমাণ') }}</th><th>{{ t('Method','পদ্ধতি') }}</th><th>{{ t('Status','অবস্থা') }}</th><th>{{ t('Submitted','জমা') }}</th><th>{{ t('Actions','অ্যাকশন') }}</th></tr></thead><tbody>
            @forelse($records as $payment)<tr>
                <td><a class="su-reference" href="{{ route('authority.admin.businesses.subscriptions.payments.show',['payment'=>$payment->id]) }}">{{ $payment->reference }}</a>@if($payment->payment_reference)<small>{{ $payment->payment_reference }}</small>@endif</td>
                <td class="su-wrap"><strong>{{ $payment->business?->name??'—' }}</strong><small>{{ $payment->plan_name }}</small></td>
                <td class="su-money">{{ $payment->currency }} {{ number_format((float)$payment->amount,2) }}</td>
                <td class="su-wrap">{{ $payment->kind==='free' ? t('Free plan','ফ্রি প্ল্যান') : t(data_get($payment->method_snapshot,'name',$payment->method?->name??''),data_get($payment->method_snapshot,'name_bn',$payment->method?->name_bn)) }}</td>
                <td>@include('portals.partials.subscription-payment-status')</td><td>{{ $payment->created_at?->format('d M Y') }}<small>{{ $payment->created_at?->format('h:i A') }}</small></td>
                <td><a class="su-button secondary small" href="{{ route('authority.admin.businesses.subscriptions.payments.show',['payment'=>$payment->id]) }}">{{ $canReview && in_array($payment->status,['pending','review'],true) ? t('Review','যাচাই') : t('View','দেখুন') }}</a></td>
            </tr>@empty<tr><td colspan="7" class="su-empty">{{ t('No subscription payments match these filters.','এই ফিল্টারে কোনো সাবস্ক্রিপশন পেমেন্ট পাওয়া যায়নি।') }}</td></tr>@endforelse
        </tbody></table></div><div class="su-pagination">@include('authority.admin.partials.list-pagination',['paginator'=>$records])</div>
    </section>
    @if($canCreate)@include('authority.admin.businesses.subscriptions.payments.partials.record-dialog')@endif
</div>
@endsection
@push('scripts')@include('portals.partials.subscription-billing-script')@endpush

@php
    $amount = static fn ($value) => '৳'.number_format((float) $value, 2);
@endphp
<dl class="op-totals" aria-label="{{ t('Order totals', 'অর্ডারের হিসাব') }}">
    <div class="op-total-row"><dt>{{ t('Subtotal', 'উপমোট') }}</dt><dd>{{ $amount($order->subtotal) }}</dd></div>
    <div class="op-total-row"><dt>{{ t('Discount', 'ছাড়') }}</dt><dd>{{ $amount($order->discount) }}</dd></div>
    <div class="op-total-row"><dt>{{ t('Delivery charge', 'ডেলিভারি চার্জ') }}</dt><dd>{{ $amount($order->shipping) }}</dd></div>
    <div class="op-total-row"><dt>{{ t('Tax / VAT', 'কর / ভ্যাট') }}<small class="op-tax-note">{{ t('Included if applicable', 'প্রযোজ্য ক্ষেত্রে মূল্যে অন্তর্ভুক্ত') }}</small></dt><dd>{{ $amount($order->tax) }}</dd></div>
    <div class="op-total-row op-total-grand"><dt>{{ $printMeta['provisional'] ? t('Provisional total', 'প্রাথমিক মোট') : t('Total', 'মোট') }}</dt><dd>{{ $amount($order->total) }}</dd></div>
    @unless($printMeta['provisional'])
        <div class="op-total-row"><dt>{{ t('Collected', 'আদায়কৃত') }}</dt><dd>{{ $amount($order->paid) }}</dd></div>
        @if((float) $order->credited > 0)<div class="op-total-row"><dt>{{ t('Return credit', 'রিটার্ন সমন্বয়') }}</dt><dd>{{ $amount($order->credited) }}</dd></div>@endif
        @if($printMeta['refunded'] > 0)<div class="op-total-row"><dt>{{ t('Refunded', 'টাকা ফেরত দেওয়া হয়েছে') }}</dt><dd>{{ $amount($printMeta['refunded']) }}</dd></div>@endif
        <div class="op-total-row op-total-due"><dt>{{ t('Due', 'বকেয়া') }}</dt><dd>{{ $amount($printMeta['due']) }}</dd></div>
        @if($printMeta['creditBalance'] > 0)<div class="op-total-row"><dt>{{ t('Remaining credit', 'অবশিষ্ট ক্রেডিট') }}</dt><dd>{{ $amount($printMeta['creditBalance']) }}</dd></div>@endif
        @if($document === 'bill' && !$printMeta['cancelled'] && (float) $order->restaurant_tendered > 0)
            <div class="op-total-row"><dt>{{ t('Tendered', 'গৃহীত টাকা') }}</dt><dd>{{ $amount($order->restaurant_tendered) }}</dd></div>
            <div class="op-total-row"><dt>{{ t('Change', 'ভাংতি ফেরত') }}</dt><dd>{{ $amount($order->restaurant_change) }}</dd></div>
        @endif
    @endunless
</dl>
@if(!$printMeta['provisional'] && ((float) $order->credited > 0 || $printMeta['refunded'] > 0))
    <p class="op-totals-note">{{ t('Collected is the original payment total. Return credit and refunds are shown separately.', 'আদায়কৃত অর্থে মূল পেমেন্টের মোট পরিমাণ দেখানো হয়েছে। রিটার্ন সমন্বয় ও টাকা ফেরত আলাদাভাবে দেখানো হয়েছে।') }}</p>
@endif

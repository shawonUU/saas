@extends('public.business.public.ecommerce.account.shell')
@section('title',$order->order_no)
@section('account_heading',t('Order details','অর্ডারের বিবরণ'))
@section('account_content')
@php
    $customerState=\App\Services\Public\Business\Public\Ecommerce\Account\Orders\OrderProgress::state($order);
    $returnForm=old('form_context')==='return';
    $cancelForm=old('form_context')==='cancel';
@endphp
<div class="ec-card">
    <div class="ec-row">
        <div><a class="ec-muted" href="{{ route('business.customer.orders') }}">← {{ t('My orders','আমার অর্ডার') }}</a><h2>{{ $order->order_no }}</h2><p>{{ $order->created_at?->format('d M Y, h:i A') }}</p></div>
        @include('public.business.public.ecommerce.account.status',['status'=>$customerState])
        <a class="ec-btn" href="{{ route('business.customer.orders.receipt',['order'=>$order->id]) }}">{{ t('Print summary','বিবরণ প্রিন্ট') }}</a>
    </div>
    <h2 style="margin-top:16px">{{ t('Delivery tracking','ডেলিভারি ট্র্যাকিং') }}</h2>
    @if(!in_array($customerState,['cancelled','rejected'],true))
        <ol class="ec-timeline" aria-label="{{ t('Order progress','অর্ডারের অগ্রগতি') }}">
            @foreach($timeline as $step)<li class="ec-step {{ $step['done']?'done':'' }}">{{ $step['label'] }}</li>@endforeach
        </ol>
    @endif
    @if($customerState==='received')
        <p>{{ t('Your order has been received and is awaiting store confirmation.','আপনার অর্ডার গ্রহণ করা হয়েছে। স্টোরের নিশ্চিতকরণের অপেক্ষায় আছে।') }}</p>
    @elseif(in_array($customerState,['cancelled','rejected'],true))
        <p>{{ t('This order will not be delivered. Contact the store if you need help.','এই অর্ডারের ডেলিভারি হবে না। সহায়তার জন্য স্টোরের সঙ্গে যোগাযোগ করুন।') }}</p>
    @elseif($order->delivery_status==='failed')
        <div class="ec-alert"><strong>{{ t('Delivery attempt was unsuccessful','ডেলিভারির চেষ্টা সফল হয়নি') }}</strong><p>{{ $order->delivery_failure_reason ?: t('The store will arrange the next step with you.','পরবর্তী পদক্ষেপের জন্য স্টোর আপনার সঙ্গে যোগাযোগ করবে।') }}</p></div>
    @elseif($order->delivery_status==='returned')
        <div class="ec-alert"><strong>{{ t('Parcel returned to the store','পার্সেল স্টোরে ফেরত এসেছে') }}</strong><p>{{ t('The store will review the parcel and any credit or refund. A delivery return does not mean a refund has been paid.','স্টোর পার্সেল এবং প্রযোজ্য টাকা ফেরতের বিষয়টি পর্যালোচনা করবে। পার্সেল ফেরত আসা মানেই টাকা ফেরত দেওয়া হয়েছে এমন নয়।') }}</p></div>
    @endif
    @if($order->tracking_number)<p style="margin-top:12px">{{ t('Tracking number','ট্র্যাকিং নম্বর') }}: <strong>{{ $order->tracking_number }}</strong></p>@endif
    @if($order->delivery_method==='own_rider' && $order->rider_name && $order->delivery_status==='shipped')
        <p>{{ t('Delivery rider','ডেলিভারি রাইডার') }}: {{ $order->rider_name }} @if($order->rider_phone) · {{ $order->rider_phone }} @endif</p>
    @elseif($order->courier_name)<p>{{ t('Courier','কুরিয়ার') }}: {{ $order->courier_name }}</p>@endif
    @if($order->dispatched_at)<p class="ec-muted">{{ t('Dispatched','পাঠানো হয়েছে') }}: {{ $order->dispatched_at->format('d M Y, h:i A') }}</p>@endif
    @if($order->delivered_at)<p class="ec-muted">{{ t('Delivered','ডেলিভারি হয়েছে') }}: {{ $order->delivered_at->format('d M Y, h:i A') }}</p>@endif
</div>

<div class="ec-card">
    <h2>{{ t('Products and payment','পণ্য ও পেমেন্ট') }}</h2>
    <div class="ec-table"><table><thead><tr><th>{{ t('Product','পণ্য') }}</th><th>{{ t('Quantity','পরিমাণ') }}</th><th>{{ t('Returned','ফেরত') }}</th><th>{{ t('Total','মোট') }}</th></tr></thead><tbody>
        @foreach($order->items as $item)<tr><td>{{ $item->name }}</td><td>{{ $item->quantity+0 }}</td><td>{{ $item->returned_quantity+0 }}</td><td>৳{{ number_format($item->line_total,2) }}</td></tr>@endforeach
    </tbody></table></div>
    @foreach(['subtotal'=>['Subtotal','উপমোট'],'discount'=>['Discount','ছাড়'],'shipping'=>['Delivery charge','ডেলিভারি চার্জ'],'tax'=>['Tax','কর'],'total'=>['Order total','অর্ডারের মোট'],'paid'=>['Payment received','প্রাপ্ত পেমেন্ট'],'credited'=>['Return credit','রিটার্ন সমন্বয়']] as $key=>$label)
        <div class="ec-row"><span>{{ t(...$label) }}</span><strong>৳{{ number_format($order->$key,2) }}</strong></div>
    @endforeach
    <div class="ec-row"><span>{{ t('Amount due','বকেয়া') }}</span><strong>৳{{ number_format(max(0,$order->total-$order->paid-$order->credited),2) }}</strong></div>
    @if($credits->isNotEmpty())
        <div class="ec-row"><span>{{ t('Refund paid','ফেরত দেওয়া টাকা') }}</span><strong>৳{{ number_format($refunded,2) }}</strong></div>
        @if($refundDue>0)<div class="ec-row"><span>{{ t('Refund remaining','ফেরতযোগ্য অবশিষ্ট টাকা') }}</span><strong>৳{{ number_format($refundDue,2) }}</strong></div>@endif
        @if($refundPending>0)<p class="ec-muted">{{ t('Refund awaiting approval','রিফান্ড অনুমোদনের অপেক্ষায়') }}: ৳{{ number_format($refundPending,2) }}</p>@endif
        <p class="ec-muted">{{ t('Return credit adjusts your order balance. A cash refund is shown separately after payment is processed.','রিটার্ন সমন্বয় অর্ডারের বকেয়া কমায়। টাকা ফেরতের পেমেন্ট সম্পন্ন হলে তা আলাদাভাবে দেখানো হয়।') }}</p>
    @endif
</div>

<div class="ec-card"><h2>{{ t('Delivery address','ডেলিভারির ঠিকানা') }}</h2><p>{{ $order->customer_name }} · {{ $order->customer_phone }}</p><p style="white-space:pre-line">{{ $order->customer_address }}</p></div>

@if($canReturn && array_sum($returnable)>0)
<div class="ec-card" id="request-return">
    <h2>{{ t('Request a return','রিটার্ন অনুরোধ করুন') }}</h2>
    <p>{{ t('Select an item and quantity. The available quantity excludes requests already under review.','পণ্য ও পরিমাণ নির্বাচন করুন। পর্যালোচনাধীন আবেদনের পরিমাণ অবশিষ্ট পরিমাণ থেকে বাদ দেওয়া আছে।') }}</p>
    <form class="ec-form" method="post" action="{{ route('business.customer.orders.return',['order'=>$order->id]) }}" data-ec-submit-once>
        @csrf<input type="hidden" name="form_context" value="return">
        <label>{{ t('Product','পণ্য') }}<select name="order_item_id" id="ec-return-item" required>
            @foreach($order->items as $item)@if(($returnable[$item->id]??0)>0)<option value="{{ $item->id }}" data-available="{{ $returnable[$item->id] }}" @selected($returnForm && (int)old('order_item_id')===(int)$item->id)>{{ $item->name }} · {{ t('Available','অবশিষ্ট') }} {{ $returnable[$item->id]+0 }}</option>@endif @endforeach
        </select></label>
        <label>{{ t('Quantity','পরিমাণ') }}<input name="quantity" id="ec-return-quantity" type="number" min="0.001" step="0.001" value="{{ $returnForm?old('quantity',1):1 }}" required></label>
        <label>{{ t('Reason','কারণ') }}<textarea name="reason" maxlength="255" required rows="3">{{ $returnForm?old('reason'):'' }}</textarea></label>
        <button class="ec-btn" type="submit">{{ t('Submit return request','রিটার্ন অনুরোধ পাঠান') }}</button>
    </form>
</div>
@endif

@if($requests->isNotEmpty())<div class="ec-card"><h2>{{ t('Return requests','রিটার্ন অনুরোধ') }}</h2>@include('public.business.public.ecommerce.account.return-list')</div>@endif

@if($cancellations->isNotEmpty() || $canCancel)
<div class="ec-card">
    <h2>{{ t('Cancellation','বাতিলের অনুরোধ') }}</h2>
    @foreach($cancellations as $cancellation)<div class="ec-row"><div><p>{{ $cancellation->reason }}</p>@if($cancellation->admin_note)<p class="ec-muted">{{ $cancellation->admin_note }}</p>@endif</div>@include('public.business.public.ecommerce.account.status',['status'=>$cancellation->status])</div>@endforeach
    @if($canCancel && !$cancellations->contains('status','pending'))
        <p>{{ t('Send a cancellation request before preparation or dispatch begins. The store must approve the cancellation.','প্রস্তুতি বা ডেলিভারি শুরু হওয়ার আগে বাতিলের অনুরোধ পাঠান। স্টোরের অনুমোদন প্রয়োজন।') }}</p>
        <form class="ec-form" method="post" action="{{ route('business.customer.orders.cancel-request',['order'=>$order->id]) }}" data-ec-submit-once>
            @csrf<input type="hidden" name="form_context" value="cancel">
            <label>{{ t('Reason','কারণ') }}<textarea name="reason" rows="2" required maxlength="255">{{ $cancelForm?old('reason'):'' }}</textarea></label>
            <button class="ec-btn" type="submit">{{ t('Request cancellation','বাতিলের অনুরোধ করুন') }}</button>
        </form>
    @endif
</div>
@endif

@if($shipments->isNotEmpty())
<details class="ec-card"><summary>{{ t('Courier updates','কুরিয়ার আপডেট') }}</summary>
    @foreach($shipments as $shipment)<div class="ec-row"><div><strong>{{ ucfirst($shipment->provider) }}</strong> · {{ $shipment->consignment_id ?: '—' }}<p class="ec-muted">{{ $shipment->updated_at?->format('d M Y, h:i A') }}</p></div><span class="ec-tag">{{ str_replace('_',' ',$shipment->status) }}</span></div>@endforeach
    <p class="ec-muted">{{ t('Last saved courier update. Delivery and payment confirmation are shown above.','কুরিয়ারের সর্বশেষ সংরক্ষিত আপডেট। ডেলিভারি ও পেমেন্ট নিশ্চিতকরণ উপরে দেখানো হয়েছে।') }}</p>
</details>
@endif
<div class="ec-card"><div class="ec-row"><h2>{{ t('Shop again','আবার কেনাকাটা') }}</h2><a class="ec-btn" href="{{ route('business.customer.orders.buy-again',['order'=>$order->id]) }}">{{ t('Buy again','আবার কিনুন') }}</a></div></div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const item=document.getElementById('ec-return-item'),qty=document.getElementById('ec-return-quantity');
    const update=(changed=false)=>{if(!item||!qty)return;const available=Number(item.selectedOptions[0]?.dataset.available||0);qty.max=String(available);if((changed||!@json($returnForm))&&Number(qty.value)>available)qty.value=String(Math.min(1,available));};
    item?.addEventListener('change',()=>update(true));update();
    document.querySelectorAll('[data-ec-submit-once]').forEach(form=>form.addEventListener('submit',event=>{
        if(form.dataset.submitting==='1'){event.preventDefault();return;}
        if(!form.checkValidity()||event.defaultPrevented)return;
        form.dataset.submitting='1';form.setAttribute('aria-busy','true');
        setTimeout(()=>form.querySelectorAll('button[type="submit"]').forEach(button=>button.disabled=true),0);
    }));
});
</script>
@endpush

@forelse($requests as $record)
<div class="ec-row">
    <div><strong>{{ $record->code }}</strong><p>{{ $record->item?->name ?: t('Returned item','ফেরত পণ্য') }} · {{ $record->quantity+0 }}</p><p class="ec-muted">{{ $record->reason }}</p>
        @if($record->admin_note)<p>{{ $record->admin_note }}</p>@endif
        @if($record->status==='pending' && $record->sale_return_id)<p class="ec-muted">{{ t('Goods received. Return approval is in progress.','পণ্য গ্রহণ করা হয়েছে। রিটার্নের অনুমোদন প্রক্রিয়া চলছে।') }}</p>@endif
        @if($record->status==='posted' && $record->saleReturn)
            <p>{{ t('Credit processed','সমন্বয় হয়েছে') }}: ৳{{ number_format($record->saleReturn->amount,2) }} · {{ t('Refund paid','টাকা ফেরত দেওয়া হয়েছে') }}: ৳{{ number_format($record->saleReturn->refunded,2) }}</p>
        @endif
        <a href="{{ route('business.customer.orders.show',['order'=>$record->order_id]) }}">{{ t('View order','অর্ডার দেখুন') }} →</a>
    </div>
    @include('public.business.public.ecommerce.account.status',['status'=>$record->status])
</div>
@empty<p>{{ t('No return requests.','কোনো রিটার্ন অনুরোধ নেই।') }}</p>@endforelse

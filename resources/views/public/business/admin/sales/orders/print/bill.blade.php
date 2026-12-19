@php
    $documentTitle = t('Bill', 'বিল');
    $amount = static fn ($value) => number_format((float) $value, 2);
    $quantity = static fn ($value) => rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
@endphp
@extends('public.business.admin.sales.orders.print.layout')

@section('document')
    <header class="op-letterhead">@include('public.business.admin.sales.orders.print.brand')</header>
    <h1 class="op-bill-title">{{ $documentTitle }}</h1>
    <p class="op-bill-reference"><strong>{{ $order->order_no }}</strong></p>
    @include('public.business.admin.sales.orders.print.status')
    <dl class="op-meta">
        <div><dt>{{ t('Date', 'তারিখ') }}</dt><dd>{{ $printMeta['orderDate'] }}</dd></div>
        <div><dt>{{ t('Channel', 'চ্যানেল') }}</dt><dd>{{ $printMeta['channelLabel'] }}</dd></div>
        <div><dt>{{ t('Service', 'সেবার ধরন') }}</dt><dd>{{ $printMeta['serviceLabel'] }}</dd></div>
        @if($order->order_type === 'restaurant')
            @if($printMeta['restaurantTableName'])<div><dt>{{ t('Table', 'টেবিল') }}</dt><dd>{{ $printMeta['restaurantTableName'] }}</dd></div>@endif
            @if($printMeta['guestCount'] > 0)<div><dt>{{ t('Guests', 'অতিথি') }}</dt><dd>{{ $printMeta['guestCount'] }}</dd></div>@endif
        @endif
        @if($printMeta['warehouseName'])<div><dt>{{ t('Warehouse', 'গুদাম') }}</dt><dd>{{ $printMeta['warehouseName'] }}</dd></div>@endif
    </dl>
    <div class="op-bill-customer">
        <p><strong>{{ $order->customer_name ?: t('Walk-in customer', 'সাধারণ গ্রাহক') }}</strong></p>
        @if($order->customer_phone)<p>{{ $order->customer_phone }}</p>@endif
        @if($order->customer_address)<p class="op-pre">{{ $order->customer_address }}</p>@endif
    </div>
    <table class="op-items">
        <thead><tr><th>{{ t('Item', 'পণ্য') }}</th><th class="op-quantity-col">{{ t('Qty', 'পরিমাণ') }}</th><th class="op-amount-col">{{ t('Amount', 'মূল্য') }} (৳)</th></tr></thead>
        <tbody>
            @forelse($order->items as $item)
                <tr>
                    <td>@include('public.business.admin.sales.orders.print.item-description')<div class="op-item-detail">{{ t('Each', 'প্রতি') }}: ৳{{ $amount($item->price) }}</div></td>
                    <td class="op-quantity-col">{{ $quantity($item->quantity) }}@if((float) $item->returned_quantity > 0)<small class="op-returned">{{ t('Returned', 'ফেরত') }}: {{ $quantity($item->returned_quantity) }}</small>@endif</td>
                    <td class="op-amount-col">{{ $amount($item->line_total) }}</td>
                </tr>
            @empty
                <tr><td class="op-empty" colspan="3">{{ t('No active order items.', 'অর্ডারে কোনো সক্রিয় পণ্য নেই।') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    @include('public.business.admin.sales.orders.print.totals')
    @if($printMeta['returnedQuantity'] > 0)<p class="op-totals-note">{{ t('Original quantities are retained; returned units are shown separately.', 'মূল পরিমাণ অপরিবর্তিত; ফেরত পণ্যের পরিমাণ আলাদাভাবে দেখানো হয়েছে।') }}</p>@endif
    @if($order->delivery_instructions)<div class="op-instructions"><h2>{{ t('Delivery instructions', 'ডেলিভারির নির্দেশনা') }}</h2><p class="op-pre">{{ $order->delivery_instructions }}</p></div>@endif
    <footer class="op-document-footer"><p>{{ t('Thank you for your order.', 'আপনার অর্ডারের জন্য ধন্যবাদ।') }}</p><p>{{ $order->order_no }}</p></footer>
@endsection

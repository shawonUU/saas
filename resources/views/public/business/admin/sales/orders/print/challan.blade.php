@php
    $documentTitle = t('Delivery Challan', 'ডেলিভারি চালান');
    $quantity = static fn ($value) => rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
@endphp
@extends('public.business.admin.sales.orders.print.layout')

@section('document')
    <header class="op-letterhead">
        @include('public.business.admin.sales.orders.print.brand')
        <div class="op-document-heading">
            <h1>{{ $documentTitle }}</h1>
            <p class="op-label">{{ t('Order reference', 'অর্ডার নম্বর') }}</p>
            <div class="op-reference">{{ $order->order_no }}</div>
            <p><span class="op-muted">{{ t('Order date', 'অর্ডারের তারিখ') }}</span><br>{{ $printMeta['orderDate'] }}</p>
        </div>
    </header>

    @include('public.business.admin.sales.orders.print.status')

    <section class="op-meta-grid">
        <div class="op-recipient">
            <h2 class="op-section-title">{{ t('Deliver to', 'প্রাপকের ঠিকানা') }}</h2>
            <p class="op-customer-name">{{ $order->customer_name ?: t('Walk-in customer', 'সাধারণ গ্রাহক') }}</p>
            @if($order->customer_phone)<p>{{ $order->customer_phone }}</p>@endif
            @if($order->customer_address)<p class="op-pre">{{ $order->customer_address }}</p>@else<p class="op-muted">{{ t('Address not recorded', 'ঠিকানা সংরক্ষিত নেই') }}</p>@endif
        </div>
        <dl class="op-meta">
            <div><dt>{{ t('Channel', 'চ্যানেল') }}</dt><dd>{{ $printMeta['channelLabel'] }}</dd></div>
            <div><dt>{{ t('Service', 'সেবার ধরন') }}</dt><dd>{{ $printMeta['serviceLabel'] }}</dd></div>
            @if($printMeta['warehouseName'])<div><dt>{{ t('Dispatch from', 'পাঠানোর গুদাম') }}</dt><dd>{{ $printMeta['warehouseName'] }}</dd></div>@endif
            <div><dt>{{ t('Delivery status', 'ডেলিভারির অবস্থা') }}</dt><dd>{{ $printMeta['deliveryLabel'] }}</dd></div>
            @if($order->dispatched_at)<div><dt>{{ t('Dispatched', 'পাঠানোর তারিখ') }}</dt><dd>{{ $order->dispatched_at->format('d M Y, h:i A') }}</dd></div>@endif
            @if($order->delivered_at)<div><dt>{{ t('Delivered', 'পৌঁছানোর তারিখ') }}</dt><dd>{{ $order->delivered_at->format('d M Y, h:i A') }}</dd></div>@endif
        </dl>
    </section>

    <table class="op-items">
        <thead>
            <tr class="op-table-reference"><th colspan="3">{{ $business->name }} · {{ $documentTitle }} · {{ $order->order_no }}</th></tr>
            <tr><th class="op-number-col">{{ t('No.', 'নং') }}</th><th>{{ t('Description', 'পণ্যের বিবরণ') }}</th><th class="op-challan-quantity">{{ t('Order quantity', 'অর্ডারের পরিমাণ') }}</th></tr>
        </thead>
        <tbody>
            @forelse($order->items as $item)
                <tr>
                    <td class="op-number-col">{{ $loop->iteration }}</td>
                    <td>@include('public.business.admin.sales.orders.print.item-description')</td>
                    <td class="op-challan-quantity">{{ $quantity($item->quantity) }}@if((float) $item->returned_quantity > 0)<small class="op-returned">{{ t('Returned', 'ফেরত') }}: {{ $quantity($item->returned_quantity) }}</small>@endif</td>
                </tr>
            @empty
                <tr><td class="op-empty" colspan="3">{{ t('No active order items.', 'অর্ডারে কোনো সক্রিয় পণ্য নেই।') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr><td colspan="2">{{ t('Total quantity', 'মোট পরিমাণ') }}</td><td class="op-challan-quantity">{{ $quantity($printMeta['totalQuantity']) }}@if($printMeta['returnedQuantity'] > 0)<small class="op-returned">{{ t('Returned', 'ফেরত') }}: {{ $quantity($printMeta['returnedQuantity']) }}</small>@endif</td></tr></tfoot>
    </table>
    @if($printMeta['returnedQuantity'] > 0)<p class="op-summary-note">{{ t('This copy retains the original order quantities. Returned units are listed separately.', 'এই কপিতে মূল অর্ডারের পরিমাণ দেখানো হয়েছে। ফেরত পণ্যের পরিমাণ আলাদাভাবে উল্লেখ আছে।') }}</p>@endif

    <section class="op-delivery-grid">
        <div>
            <h2 class="op-section-title">{{ t('Courier / rider', 'কুরিয়ার / রাইডার') }}</h2>
            @if($order->delivery_method === 'own_rider')
                <p><strong>{{ $order->rider_name ?: t('Not assigned', 'নির্ধারিত হয়নি') }}</strong></p>
                @if($order->rider_phone)<p>{{ $order->rider_phone }}</p>@endif
            @else
                <p><strong>{{ $order->courier_name ?: t('Not assigned', 'নির্ধারিত হয়নি') }}</strong></p>
            @endif
        </div>
        <div>
            <h2 class="op-section-title">{{ t('Tracking number', 'ট্র্যাকিং নম্বর') }}</h2>
            <p>{{ $order->tracking_number ?: '—' }}</p>
        </div>
    </section>
    @if($order->delivery_instructions)<div class="op-instructions"><h2>{{ t('Delivery instructions', 'ডেলিভারির নির্দেশনা') }}</h2><p class="op-pre">{{ $order->delivery_instructions }}</p></div>@endif

    <div class="op-signatures">
        <div class="op-signature">{{ t('Prepared by', 'প্রস্তুত করেছেন') }}<small>{{ t('Name & signature', 'নাম ও স্বাক্ষর') }}</small></div>
        <div class="op-signature">{{ t('Dispatched by', 'পাঠিয়েছেন') }}<small>{{ t('Name & signature', 'নাম ও স্বাক্ষর') }}</small></div>
        <div class="op-signature">{{ t('Received by', 'গ্রহণ করেছেন') }}<small>{{ t('Name, signature & date', 'নাম, স্বাক্ষর ও তারিখ') }}</small></div>
    </div>
    <footer class="op-document-footer"><p>{{ t('Please check the items and quantities before signing.', 'স্বাক্ষরের আগে পণ্য ও পরিমাণ মিলিয়ে নিন।') }}</p><p>{{ t('Order reference', 'অর্ডার নম্বর') }}: {{ $order->order_no }}</p></footer>
@endsection

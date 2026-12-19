@php
    $documentTitle = t('Invoice', 'ইনভয়েস');
    $amount = static fn ($value) => '৳'.number_format((float) $value, 2);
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
            <h2 class="op-section-title">{{ t('Bill to', 'যার নামে বিল') }}</h2>
            <p class="op-customer-name">{{ $order->customer_name ?: t('Walk-in customer', 'সাধারণ গ্রাহক') }}</p>
            @if($order->customer_phone)<p>{{ $order->customer_phone }}</p>@endif
            @if($order->customer_email)<p>{{ $order->customer_email }}</p>@endif
            @if($order->customer_address)<p class="op-pre">{{ $order->customer_address }}</p>@endif
        </div>
        <dl class="op-meta">
            <div><dt>{{ t('Channel', 'চ্যানেল') }}</dt><dd>{{ $printMeta['channelLabel'] }}</dd></div>
            <div><dt>{{ t('Service', 'সেবার ধরন') }}</dt><dd>{{ $printMeta['serviceLabel'] }}</dd></div>
            @if($printMeta['warehouseName'])<div><dt>{{ t('Warehouse', 'গুদাম') }}</dt><dd>{{ $printMeta['warehouseName'] }}</dd></div>@endif
            @if($order->service_type === 'delivery' || $order->channel === 'online')<div><dt>{{ t('Delivery status', 'ডেলিভারির অবস্থা') }}</dt><dd>{{ $printMeta['deliveryLabel'] }}</dd></div>@endif
        </dl>
    </section>

    <table class="op-items">
        <thead>
            <tr class="op-table-reference"><th colspan="5">{{ $business->name }} · {{ $documentTitle }} · {{ $order->order_no }}</th></tr>
            <tr><th class="op-number-col">{{ t('No.', 'নং') }}</th><th>{{ t('Description', 'পণ্যের বিবরণ') }}</th><th class="op-quantity-col">{{ t('Qty', 'পরিমাণ') }}</th><th class="op-price-col">{{ t('Unit price', 'একক মূল্য') }}</th><th class="op-amount-col">{{ t('Amount', 'মূল্য') }}</th></tr>
        </thead>
        <tbody>
            @forelse($order->items as $item)
                <tr>
                    <td class="op-number-col">{{ $loop->iteration }}</td>
                    <td>@include('public.business.admin.sales.orders.print.item-description')<div class="op-item-detail op-mobile-price">{{ t('Unit price', 'একক মূল্য') }}: {{ $amount($item->price) }}</div></td>
                    <td class="op-quantity-col">{{ $quantity($item->quantity) }}@if((float) $item->returned_quantity > 0)<small class="op-returned">{{ t('Returned', 'ফেরত') }}: {{ $quantity($item->returned_quantity) }}</small>@endif</td>
                    <td class="op-price-col">{{ $amount($item->price) }}</td>
                    <td class="op-amount-col">{{ $amount($item->line_total) }}</td>
                </tr>
            @empty
                <tr><td class="op-empty" colspan="5">{{ t('No active order items.', 'অর্ডারে কোনো সক্রিয় পণ্য নেই।') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <section class="op-summary-grid">
        <div>
            <p class="op-summary-note">{{ t('Total quantity', 'মোট পরিমাণ') }}: <strong>{{ $quantity($printMeta['totalQuantity']) }}</strong>@if($printMeta['returnedQuantity'] > 0)<br>{{ t('Returned quantity', 'ফেরত পরিমাণ') }}: <strong>{{ $quantity($printMeta['returnedQuantity']) }}</strong>@endif</p>
            @if($printMeta['returnedQuantity'] > 0)<p class="op-summary-note">{{ t('Original quantities and invoice amounts are retained. Returns are shown separately.', 'মূল পরিমাণ ও ইনভয়েসের মূল্য অপরিবর্তিত রাখা হয়েছে। রিটার্ন আলাদাভাবে দেখানো হয়েছে।') }}</p>@endif
            @if($order->delivery_instructions)<div class="op-instructions"><h2>{{ t('Delivery instructions', 'ডেলিভারির নির্দেশনা') }}</h2><p class="op-pre">{{ $order->delivery_instructions }}</p></div>@endif
        </div>
        <div>@include('public.business.admin.sales.orders.print.totals')</div>
    </section>

    <div class="op-signatures op-signatures-two">
        <div class="op-signature">{{ t('Customer signature', 'গ্রাহকের স্বাক্ষর') }}</div>
        <div class="op-signature">{{ t('Authorized signature', 'অনুমোদনকারীর স্বাক্ষর') }}</div>
    </div>
    <footer class="op-document-footer"><p>{{ t('Thank you for your order.', 'আপনার অর্ডারের জন্য ধন্যবাদ।') }}</p><p>{{ t('Order reference', 'অর্ডার নম্বর') }}: {{ $order->order_no }}</p></footer>
@endsection

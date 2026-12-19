<!doctype html>
<html lang="{{ session('portal_lang', 'en') }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="order-print-document" content="{{ $document }}">
    <title>{{ $documentTitle }} · {{ $order->order_no }}</title>
    @include('portals.partials.ui-theme-bootstrap')
    @include('public.business.admin.sales.orders.print.styles')
</head>
<body class="op-page {{ $document === 'bill' ? 'op-page-bill' : 'op-page-a4' }}" data-order-document="{{ $document }}" data-paper-width="{{ $document === 'bill' ? $paperWidth : 'a4' }}" style="--op-paper-width:{{ $paperWidth }}mm;--op-bill-content:{{ $paperWidth - 6 }}mm">
    <header class="op-toolbar print-toolbar" aria-label="{{ t('Print controls', 'প্রিন্ট নিয়ন্ত্রণ') }}">
        <div class="op-toolbar-top">
            <a class="op-button op-back" href="{{ $backUrl }}">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m14 6-6 6 6 6M8 12h12"/></svg>
                {{ t('Back to order', 'অর্ডারে ফিরুন') }}
            </a>
            <span class="op-preview-reference">{{ $order->order_no }}</span>
            <button class="op-button op-print-button" type="button" onclick="window.print()">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 8V3h10v5M7 17H4a1 1 0 0 1-1-1v-6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v6a1 1 0 0 1-1 1h-3M7 14h10v7H7z"/><path d="M17 11h1"/></svg>
                {{ t('Print', 'প্রিন্ট করুন') }}
            </button>
        </div>
        <div class="op-toolbar-bottom">
            <nav class="op-document-tabs" aria-label="{{ t('Print document', 'প্রিন্টের ডকুমেন্ট') }}">
                <a href="{{ $printUrls['invoice'] }}" @if($document === 'invoice') aria-current="page" @endif>{{ t('Invoice', 'ইনভয়েস') }} <span>A4</span></a>
                <a href="{{ $printUrls['challan'] }}" @if($document === 'challan') aria-current="page" @endif>{{ t('Challan', 'চালান') }} <span>A4</span></a>
                <a href="{{ $printUrls['bill'] }}" @if($document === 'bill') aria-current="page" @endif>{{ t('Bill', 'বিল') }} <span>{{ t('POS', 'পস') }}</span></a>
            </nav>
            @if($document === 'bill')
                <div class="op-paper-options" role="group" aria-label="{{ t('Bill paper width', 'বিলের কাগজের প্রস্থ') }}">
                    <span>{{ t('Paper', 'কাগজ') }}</span>
                    <a href="{{ $printUrls['bill'] }}?paper=80" @if($paperWidth === 80) aria-current="true" @endif>80 {{ t('mm', 'মিমি') }}</a>
                    <a href="{{ $printUrls['bill'] }}?paper=58" @if($paperWidth === 58) aria-current="true" @endif>58 {{ t('mm', 'মিমি') }}</a>
                </div>
            @endif
        </div>
        <p class="op-print-hint">@if($document === 'bill'){{ t('Choose the matching roll width in your printer settings. Turn off browser headers and footers.', 'প্রিন্টারের সেটিংসে একই প্রস্থের রোল নির্বাচন করুন। ব্রাউজারের হেডার ও ফুটার বন্ধ রাখুন।') }}@else{{ t('A4 portrait · Print at 100% scale. Turn off browser headers and footers for a clean copy.', 'A4 পোর্ট্রেট · ১০০% স্কেলে প্রিন্ট করুন। পরিষ্কার কপির জন্য ব্রাউজারের হেডার ও ফুটার বন্ধ রাখুন।') }}@endif</p>
    </header>

    <main class="op-preview" aria-label="{{ t('Print preview', 'প্রিন্ট প্রিভিউ') }}">
        <article class="op-document {{ $document === 'bill' ? 'op-bill' : 'op-a4' }}" data-order-document="{{ $document }}">
            @yield('document')
        </article>
    </main>
</body>
</html>

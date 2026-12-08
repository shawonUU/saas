@extends('public.business.admin.layout')
@section('content')
@php
    $typeLabels = [
        'opening_balance' => t('Opening balance', 'প্রারম্ভিক মজুত'),
        'owner_contribution' => t('Owner contribution', 'মালিকের দেওয়া পণ্য'),
        'free_receipt' => t('Free samples / bonus', 'বিনামূল্যের নমুনা / বোনাস'),
    ];
    $postingLabels = [
        'not_posted' => t('Not posted', 'পোস্ট হয়নি'),
        'posting' => t('Posting', 'পোস্ট হচ্ছে'),
        'posted' => t('Posted', 'পোস্ট হয়েছে'),
    ];
@endphp
<div class="ret-page listui-page">
    @include('public.business.admin.retail._styles')
    @include('public.business.admin.shared.list-ui.styles')
    @include('public.business.admin.sidebar')
    <div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
    <main class="workspace-content">
        <div class="ret-title">
            <div>
                <button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle aria-label="{{ t('Open navigation','মেনু খুলুন') }}">☰</button>
                <h1>{{ t('Stock In', 'স্টক ইন') }}</h1>
            </div>
            <div class="ret-actions">
                @if($canReceiveOrder)
                    <a class="ret-btn alt" href="{{ route('business.admin.purchase.purchase-orders.index', ['business' => $businessKey]) }}">{{ t('Receive against a PO', 'ক্রয় আদেশ থেকে গ্রহণ') }}</a>
                @endif
                @if($canReceivePurchase)
                    <a class="ret-btn alt" href="{{ route('business.admin.purchase.receiving.create', ['business' => $businessKey]) }}">{{ t('Purchase without a PO', 'ক্রয় আদেশ ছাড়া ক্রয় গ্রহণ') }}</a>
                @endif
                @if($permissions['create'])
                    <button type="button" class="ret-btn" data-listui-open="stock-in-create">{{ t('New direct receipt', 'সরাসরি স্টক গ্রহণ') }}</button>
                @endif
            </div>
        </div>

        @if(session('success'))<div class="ret-toast" role="status">{{ session('success') }}</div>@endif
        @if($permissions['create'])
            @include('public.business.admin.inventory.stock-in.form')
        @endif

        <section class="ret-card">
            <div class="ret-title">
                <h2>{{ t('Direct receipts', 'সরাসরি গ্রহণের রসিদ') }}</h2>
                @if($canViewReceipts)
                    <a href="{{ route('business.admin.purchase.receiving.index', ['business' => $businessKey]) }}">{{ t('View purchase receipts', 'ক্রয়ের রসিদ দেখুন') }}</a>
                @endif
            </div>
            @include('public.business.admin.shared.list-ui.standalone-toolbar')
            <div class="ret-table-wrap">
                <table class="ret-table">
                    <thead>
                        <tr>
                            <th>{{ t('Receipt / reference', 'রসিদ / রেফারেন্স') }}</th><th>{{ t('Type', 'ধরন') }}</th>
                            <th>{{ t('Warehouse', 'গুদাম') }}</th><th>{{ t('Items', 'পণ্য') }}</th>
                            <th>{{ t('Value', 'মূল্য') }}</th><th>{{ t('Approval', 'অনুমোদন') }}</th>
                            <th>{{ t('Posting', 'পোস্টিং') }}</th><th>{{ t('Created', 'তৈরির তারিখ') }}</th>
                        </tr>
                        <tr id="listui-colfilters" data-listui-filter-row>
                            <th><input class="cfg-input" form="listui-standard-form" name="f[reference]" aria-label="{{ t('Reference','রেফারেন্স') }}" value="{{ is_scalar(request('f.reference')) ? request('f.reference') : '' }}"></th>
                            <th><select class="cfg-input" form="listui-standard-form" name="f[type]" aria-label="{{ t('Receipt type','গ্রহণের ধরন') }}">
                                <option value="">{{ t('All','সব') }}</option>
                                @foreach($typeLabels as $value => $label)<option value="{{ $value }}" @selected(request('f.type') === $value)>{{ $label }}</option>@endforeach
                            </select></th>
                            <th></th><th></th><th></th>
                            <th>@include('public.business.admin.shared.list-ui.approval-filter', ['filterForm' => 'listui-standard-form'])</th>
                            <th><select class="cfg-input" form="listui-standard-form" name="f[posting_status]" aria-label="{{ t('Posting status','পোস্টিংয়ের অবস্থা') }}">
                                <option value="">{{ t('All','সব') }}</option>
                                @foreach($postingLabels as $value => $label)<option value="{{ $value }}" @selected(request('f.posting_status') === $value)>{{ $label }}</option>@endforeach
                            </select></th>
                            <th><input class="cfg-input" type="date" form="listui-standard-form" name="f[created_at]" value="{{ is_scalar(request('f.created_at')) ? request('f.created_at') : '' }}" aria-label="{{ t('Creation date','তৈরির তারিখ') }}"></th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($records as $receipt)
                        <tr data-audit-table="stock_in_receipts" data-audit-id="{{ $receipt->id }}">
                            <td>{{ $receipt->code }}<br>{{ $receipt->reference }}</td>
                            <td>{{ $typeLabels[$receipt->type] ?? $receipt->type }}</td>
                            <td>{{ $receipt->warehouse ? t($receipt->warehouse->name, $receipt->warehouse->name_bn) : '—' }}</td>
                            <td>
                                <details><summary>{{ $receipt->items->count() }} {{ t('items', 'টি পণ্য') }}</summary>
                                    @foreach($receipt->items as $line)
                                        <div>{{ $line->variant?->product ? t($line->variant->product->name, $line->variant->product->name_bn) : '—' }} · {{ $line->variant?->sku ?? '#'.$line->variant_id }} · {{ number_format((float) $line->quantity, 3) }} × {{ number_format((float) $line->unit_cost, 2) }}</div>
                                    @endforeach
                                    @if($receipt->note)<p>{{ $receipt->note }}</p>@endif
                                </details>
                            </td>
                            <td>{{ number_format((float) $receipt->total, 2) }}</td>
                            <td>@include('portals.partials.approval-status', ['approvalRecord' => $receipt])</td>
                            <td>{{ $postingLabels[$receipt->posting_status] ?? $receipt->posting_status }}</td>
                            <td>{{ $receipt->created_at?->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8">{{ t('No direct receipts found for this branch.', 'এই শাখায় সরাসরি গ্রহণের কোনো রসিদ পাওয়া যায়নি।') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @include('public.business.admin.shared.list-ui.pagination', ['paginator' => $records])
        </section>
    </main>
</div>
@include('public.business.admin.shared.list-ui.scripts')
@endsection

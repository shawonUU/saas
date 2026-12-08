
@extends('public.business.admin.layout')

@section('content')

<div class="ret-page">

    @include('public.business.admin.retail._styles')
    @include('public.business.admin.sidebar')

    <div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>

    <main class="workspace-content">

        {{-- Page Header --}}
        <div class="ret-title">
            <div>
                <button
                    type="button"
                    class="ret-btn alt ret-mobile-nav"
                    data-ws-sidebar-toggle
                >
                    ☰
                </button>

                <h1>{{ t('Order Details', 'অর্ডারের বিস্তারিত') }}</h1>

                <p>{{ t('Business workspace', 'বিজনেস ওয়ার্কস্পেস') }}</p>
            </div>

            <div class="ret-actions">
                <a
                    href="{{ route('business.admin.dashboard') }}"
                    class="ret-btn alt"
                >
                    {{ t('Dashboard', 'ড্যাশবোর্ড') }}
                </a>
            </div>
        </div>

        {{-- Flash Messages --}}
        @if (session('success'))
            <div class="ret-toast">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="ret-error">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- Order Selection --}}
        @if (!$order)

            <div class="ret-card">

                <label>
                    {{ t('Select Order', 'অর্ডার নির্বাচন করুন') }}
                </label>

                <div class="ret-table-wrap">
                    <table class="ret-table">
                        <thead>
                            <tr>
                                <th>{{ t('Order', 'অর্ডার') }}</th>
                                <th>{{ t('Date', 'তারিখ') }}</th>
                                <th>{{ t('Amount', 'টাকা') }}</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($orders as $o)
                                <tr
                                    data-audit-table="orders"
                                    data-audit-id="{{ $o->id }}"
                                >
                                    <td>
                                        <a href="{{ route('business.admin.sales.orders.show', ['order' => $o->id]) }}">
                                            {{ $o->order_no }}
                                        </a>
                                    </td>

                                    <td>{{ $o->created_at }}</td>

                                    <td>{{ $o->total }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3">
                                        {{ t('No orders found', 'কোনো অর্ডার পাওয়া যায়নি') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

            </div>

        @else

            @php
                $isPosted = $order->posting_status === 'posted';

                $hasPendingCancellation = $cancellations->contains(
                    'approval_status',
                    'Pending'
                );

                $canCancelOrder =
                    !$hasPendingCancellation
                    && $order->channel !== 'restaurant'
                    && $order->status === 'confirmed'
                    && (float) $order->paid === 0.0
                    && (float) $order->credited === 0.0
                    && in_array(
                        $order->delivery_status,
                        ['pending', 'packed'],
                        true
                    );

                $canViewPosReceipt =
                    $order->channel === 'pos'
                    && $isPosted
                    && $order->status === 'confirmed';

                $dueAmount = max(
                    0,
                    (float) $order->total
                    - (float) $order->paid
                    - (float) $order->credited
                );

                $showDueAmount =
                    !$order->approval_input || $isPosted;
            @endphp

            {{-- Order Details --}}
            <div class="ret-card">

                <div class="ret-grid">

                    {{-- Order Information --}}
                    <div>
                        <strong>{{ $order->order_no }}</strong>

                        <p>
                            {{ t('Location', 'লোকেশন') }}:

                            @if ($orderBranch)
                                {{ $orderBranch }}

                                @if ($orderWarehouse)
                                    · {{ $orderWarehouse }}
                                @endif
                            @else
                                {{ t('Legacy / unallocated', 'পুরোনো / অনির্ধারিত') }}
                            @endif
                        </p>

                        <p>
                            {{ t('Channel', 'চ্যানেল') }}:
                            {{ $order->channel }}
                        </p>

                        <p>
                            {{ t('Status', 'অবস্থা') }}:
                            {{ $order->status }}
                        </p>

                        @if ($order->approval_input)

                            <p>
                                {{ t('Approval', 'অনুমোদন') }}:
                                {{ $order->approval_status }}

                                ·

                                {{ t('Posting', 'পোস্টিং') }}:
                                {{ $order->posting_status }}
                            </p>

                            @unless ($isPosted)
                                <p>
                                    {{ t(
                                        'Not posted. Do not collect payment or deliver goods.',
                                        'পোস্ট হয়নি। পেমেন্ট গ্রহণ বা পণ্য হস্তান্তর করবেন না।'
                                    ) }}
                                </p>
                            @endunless

                        @endif
                    </div>

                    {{-- Customer Information --}}
                    <div>
                        <strong>
                            {{ $order->customer_name }}
                        </strong>

                        <p>{{ $order->customer_phone }}</p>
                        <p>{{ $order->customer_address }}</p>
                    </div>

                    {{-- Payment Information --}}
                    <div>
                        <strong>
                            {{ t('Amount', 'পরিমাণ') }}:
                            {{ $order->total }}
                        </strong>

                        <p>
                            {{ t('Paid', 'পরিশোধ') }}:
                            {{ $order->paid }}
                        </p>

                        <p>
                            {{ t('Due', 'বকেয়া') }}:

                            @if ($showDueAmount)
                                {{ number_format($dueAmount, 2) }}
                            @else
                                —
                            @endif
                        </p>
                    </div>

                </div>

                {{-- Order Items --}}
                <div class="ret-table-wrap">
                    <table class="ret-table">

                        <thead>
                            <tr>
                                <th>SKU</th>
                                <th>{{ t('Item', 'পণ্য') }}</th>
                                <th>{{ t('Quantity', 'পরিমাণ') }}</th>
                                <th>{{ t('Price', 'মূল্য') }}</th>
                                <th>{{ t('Returned', 'রিটার্ন') }}</th>
                                <th>{{ t('Amount', 'টাকা') }}</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($order->items as $item)

                                <tr>
                                    <td>
                                        {{ $item->variant?->sku }}
                                    </td>

                                    <td>
                                        {{ $item->name }}
                                    </td>

                                    <td>
                                        {{ $item->quantity }}
                                    </td>

                                    <td>
                                        {{ $item->price }}
                                    </td>

                                    <td>
                                        {{ $item->returned_quantity }}
                                    </td>

                                    <td>
                                        {{ $item->line_total }}
                                    </td>
                                </tr>

                            @empty

                                <tr>
                                    <td colspan="6">
                                        {{ t('No items found', 'কোনো পণ্য পাওয়া যায়নি') }}
                                    </td>
                                </tr>

                            @endforelse
                        </tbody>

                    </table>
                </div>

                {{-- Cancel Order --}}
                @if ($canCancelOrder)

                    <form
                        method="POST"
                        action="{{ route('business.admin.sales.orders.cancel', ['order' => $order->id]) }}"
                        onsubmit="return confirm('Submit cancellation? Stock and accounts reverse only after required approval. Continue?')"
                    >

                        @csrf

                        <input
                            type="hidden"
                            name="branch_context_id"
                            value="{{ request()->attributes->get('current_branch')?->id }}"
                        >

                        <input
                            type="hidden"
                            name="request_key"
                            value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}"
                        >

                        <button
                            type="submit"
                            class="ret-btn danger"
                        >
                            {{ t('Cancel Unpaid Order', 'অপরিশোধিত অর্ডার বাতিল') }}
                        </button>

                    </form>

                @endif

                {{-- Cancellation Requests --}}
                @foreach ($cancellations as $instruction)

                    <p>
                        {{ t('Cancellation request', 'বাতিল আবেদন') }}

                        #{{ $instruction->id }}:

                        {{ $instruction->approval_status }}

                        ·

                        {{ $instruction->posting_status }}
                    </p>

                @endforeach

                {{-- POS Receipt --}}
                @if ($canViewPosReceipt)

                    <p>
                        <a
                            class="ret-btn alt"
                            href="{{ route('business.admin.sales.retail-pos.receipt', ['order' => $order->id]) }}"
                        >
                            {{ t('View POS receipt', 'পস রসিদ দেখুন') }}
                        </a>
                    </p>

                @endif

                <hr class="ret-divider">

                {{-- Order Summary --}}
                <p>
                    Subtotal: {{ $order->subtotal }}
                    |
                    Discount: {{ $order->discount }}
                    |
                    Delivery: {{ $order->shipping }}
                    |
                    Tax: {{ $order->tax }}
                    |
                    Total: {{ $order->total }}
                </p>

            </div>

        @endif

    </main>

</div>

@endsection


@extends('public.business.public.ecommerce.layout')

@section('title', t('Checkout', 'চেকআউট'))

@section('content')
    @php
        $checkoutCustomer = auth('business_customer')->user();

        if ($checkoutCustomer && (int) $checkoutCustomer->business_id !== (int) $business->id) {
            $checkoutCustomer = null;
        }
    @endphp

    <div class="sf-page-heading">
        <a class="sf-back" href="{{ route('business.customer.cart') }}">‹</a>
        <h1>{{ t('Checkout', 'চেকআউট') }}</h1>
    </div>

    @if ($errors->any())
        <div class="sf-alert">{{ $errors->first() }}</div>
    @endif

    <form
        id="sf-checkout-form"
        method="POST"
        action="{{ route('business.customer.shop.checkout') }}"
        data-quote-url="{{ route('business.customer.checkout.quote') }}"
    >
        @csrf

        <input
            type="hidden"
            name="request_key"
            value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}"
        >

        <div id="sf-cart-hidden"></div>

        <div class="sf-checkout-layout">
            <div class="sf-checkout-left">
                <section class="sf-panel sf-customer-fields">

                    @if (($savedAddresses ?? collect())->isNotEmpty())
                        <label>
                            {{ t('Choose saved address', 'সংরক্ষিত ঠিকানা নির্বাচন করুন') }}

                            <select id="ec-saved-address">
                                <option value="">
                                    {{ t('Enter manually', 'নিজে লিখুন') }}
                                </option>

                                @foreach ($savedAddresses as $address)
                                    <option
                                        value="{{ $address->id }}"
                                        data-recipient="{{ $address->recipient }}"
                                        data-phone="{{ $address->phone }}"
                                        data-district="{{ $address->district }}"
                                        data-city="{{ $address->city }}"
                                        data-address="{{ $address->address_line }}"
                                    >
                                        {{ $address->label }} · {{ $address->city }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @endif

                    <div class="sf-fields">
                        <label>
                            {{ t('Name', 'নাম') }} <em>*</em>
                            <input
                                type="text"
                                name="customer_name"
                                required
                                maxlength="255"
                                value="{{ old('customer_name', $checkoutCustomer?->name) }}"
                                placeholder="{{ t('Enter your name', 'আপনার নাম লিখুন') }}"
                            >
                        </label>

                        <label>
                            {{ t('Phone', 'ফোন') }} <em>*</em>
                            <input
                                type="tel"
                                name="customer_phone"
                                required
                                maxlength="40"
                                value="{{ old('customer_phone', $checkoutCustomer?->phone) }}"
                                placeholder="01XXXXXXXXX"
                            >
                        </label>

                        <label>
                            {{ t('Email', 'ইমেইল') }}
                            <input
                                type="email"
                                name="customer_email"
                                maxlength="255"
                                value="{{ old('customer_email', $checkoutCustomer?->email) }}"
                                placeholder="name@example.com"
                            >
                        </label>

                        <label>
                            {{ t('Emergency Number', 'বিকল্প নম্বর') }}
                            <input
                                type="tel"
                                name="emergency_phone"
                                maxlength="40"
                                value="{{ old('emergency_phone') }}"
                                placeholder="01XXXXXXXXX"
                            >
                        </label>

                        <label>
                            {{ t('District', 'জেলা') }} <em>*</em>
                            <input
                                type="text"
                                name="district"
                                required
                                maxlength="100"
                                value="{{ old('district') }}"
                                placeholder="{{ t('Enter district', 'জেলা লিখুন') }}"
                            >
                        </label>

                        <label>
                            {{ t('City / Area', 'শহর / এলাকা') }} <em>*</em>
                            <input
                                type="text"
                                name="city"
                                required
                                maxlength="100"
                                value="{{ old('city') }}"
                                placeholder="{{ t('Enter city', 'শহর লিখুন') }}"
                            >
                        </label>

                        <label>
                            {{ t('Address', 'ঠিকানা') }} <em>*</em>
                            <input
                                type="text"
                                name="address_line"
                                required
                                maxlength="1400"
                                value="{{ old('address_line') }}"
                                placeholder="{{ t('House, road and area', 'বাড়ি, রাস্তা এবং এলাকা') }}"
                            >
                        </label>

                        <label>
                            {{ t('Delivery Method', 'ডেলিভারি পদ্ধতি') }} <em>*</em>

                            <select
                                id="sf-shipping"
                                name="shipping_method_id"
                                @if ($shippings->isNotEmpty()) required @endif
                            >
                                <option value="">
                                    {{ $shippings->isEmpty()
                                        ? t('Arrange delivery later', 'ডেলিভারি পরে নির্ধারণ করুন')
                                        : t('Select delivery method', 'ডেলিভারি পদ্ধতি বেছে নিন') }}
                                </option>

                                @foreach ($shippings as $method)
                                    <option
                                        value="{{ $method->id }}"
                                        data-charge="{{ $method->charge }}"
                                        @selected((int) old('shipping_method_id') === (int) $method->id)
                                    >
                                        {{ $method->name }} · ৳{{ number_format($method->charge, 2) }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    </div>

                    <label>
                        {{ t('Note', 'নোট') }}
                        <textarea
                            name="customer_note"
                            rows="3"
                            maxlength="450"
                            placeholder="{{ t('Optional order notes', 'অর্ডার সংক্রান্ত নোট (ঐচ্ছিক)') }}"
                        >{{ old('customer_note') }}</textarea>
                    </label>

                    <input
                        type="hidden"
                        name="customer_address"
                        id="sf-full-address"
                        value="{{ old('customer_address') }}"
                    >
                </section>

                <section class="sf-panel sf-cart-preview-panel">
                    <h2>{{ t('Order Items', 'অর্ডারের পণ্য') }}</h2>

                    <div id="sf-checkout-items"></div>

                    <p id="sf-cart-empty" class="sf-empty" hidden>
                        {{ t('No items selected.', 'কোনো পণ্য নির্বাচন করা হয়নি।') }}
                        <a href="{{ route('business.customer.cart') }}">
                            {{ t('Go to Cart', 'কার্টে যান') }}
                        </a>
                    </p>
                </section>
            </div>

            <aside class="sf-panel sf-checkout-summary">
                <h2>{{ t('Order Summary', 'অর্ডারের হিসাব') }}</h2>

                <div class="sf-summary">
                    <div>
                        <span>{{ t('Total Product Price', 'মোট পণ্যের মূল্য') }}</span>
                        <b id="sf-subtotal">৳ 0.00</b>
                    </div>

                    <div>
                        <span>{{ t('Coupon Discount', 'কুপন ছাড়') }}</span>
                        <b id="sf-coupon-discount">৳ 0.00</b>
                    </div>

                    <div>
                        <span>{{ t('Shipping & Courier Charges', 'ডেলিভারি চার্জ') }}</span>
                        <b id="sf-delivery">৳ 0.00</b>
                    </div>

                    <div class="sf-summary-total">
                        <span>{{ t('Grand Price', 'সর্বমোট') }}</span>
                        <b id="sf-est-total">৳ 0.00</b>
                    </div>
                </div>

                <div class="sf-shipping-note">
                    {{ t(
                        'Your payment amount is confirmed when you place the order.',
                        'অর্ডার দেওয়ার সময় চূড়ান্ত মূল্য নিশ্চিত হবে।'
                    ) }}
                </div>

                <div class="sf-payment-choice">
                    <strong>{{ t('Payment Method', 'পেমেন্ট পদ্ধতি') }}</strong>

                    <label>
                        <input
                            type="radio"
                            name="payment_choice"
                            value="cod"
                            @checked(old('payment_choice', 'cod') !== 'sslcommerz' || !$onlinePaymentEnabled)
                        >
                        {{ t('Cash on Delivery', 'ক্যাশ অন ডেলিভারি') }}
                    </label>

                    @if ($onlinePaymentEnabled)
                        <label>
                            <input
                                type="radio"
                                name="payment_choice"
                                value="sslcommerz"
                                @checked(old('payment_choice') === 'sslcommerz')
                            >
                            {{ t('Pay Online', 'অনলাইনে পরিশোধ') }}
                        </label>
                    @endif
                </div>

                <div class="sf-coupon">
                    <input
                        type="text"
                        name="coupon_code"
                        maxlength="50"
                        placeholder="{{ t('Coupon Code', 'কুপন কোড') }}"
                        value="{{ old('coupon_code') }}"
                    >

                    <button type="button" id="sf-apply-coupon">
                        {{ t('Apply', 'প্রয়োগ করুন') }}
                    </button>
                </div>

                <small id="sf-coupon-feedback" class="sf-hint" role="status"></small>

                <button
                    id="sf-place-order"
                    class="sf-btn sf-checkout-btn"
                    type="submit"
                >
                    {{ t('Place order', 'অর্ডার নিশ্চিত করুন') }}
                </button>
            </aside>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const select = document.getElementById('ec-saved-address');

            select?.addEventListener('change', () => {
                if (!select.value) return;

                const data = select.selectedOptions[0].dataset;
                const form = document.getElementById('sf-checkout-form');

                const fields = {
                    customer_name: 'recipient',
                    customer_phone: 'phone',
                    district: 'district',
                    city: 'city',
                    address_line: 'address'
                };

                for (const [name, key] of Object.entries(fields)) {
                    const input = form.elements.namedItem(name);

                    if (input) {
                        input.value = data[key];

                        input.dispatchEvent(new Event('input', {
                            bubbles: true
                        }));

                        input.dispatchEvent(new Event('change', {
                            bubbles: true
                        }));
                    }
                }
            });
        });
    </script>
@endpush

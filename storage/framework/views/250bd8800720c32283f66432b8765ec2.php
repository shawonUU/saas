<?php $__env->startSection('title', t('Checkout', 'চেকআউট')); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $checkoutCustomer = auth('business_customer')->user();

        if ($checkoutCustomer && (int) $checkoutCustomer->business_id !== (int) $business->id) {
            $checkoutCustomer = null;
        }
    ?>

    <div class="sf-page-heading">
        <a class="sf-back" href="<?php echo e(route('business.customer.cart')); ?>">‹</a>
        <h1><?php echo e(t('Checkout', 'চেকআউট')); ?></h1>
    </div>

    <?php if($errors->any()): ?>
        <div class="sf-alert"><?php echo e($errors->first()); ?></div>
    <?php endif; ?>

    <form
        id="sf-checkout-form"
        method="POST"
        action="<?php echo e(route('business.customer.shop.checkout')); ?>"
        data-quote-url="<?php echo e(route('business.customer.checkout.quote')); ?>"
    >
        <?php echo csrf_field(); ?>

        <input
            type="hidden"
            name="request_key"
            value="<?php echo e(old('request_key', (string) \Illuminate\Support\Str::uuid())); ?>"
        >

        <div id="sf-cart-hidden"></div>

        <div class="sf-checkout-layout">
            <div class="sf-checkout-left">
                <section class="sf-panel sf-customer-fields">

                    <?php if(($savedAddresses ?? collect())->isNotEmpty()): ?>
                        <label>
                            <?php echo e(t('Choose saved address', 'সংরক্ষিত ঠিকানা নির্বাচন করুন')); ?>


                            <select id="ec-saved-address">
                                <option value="">
                                    <?php echo e(t('Enter manually', 'নিজে লিখুন')); ?>

                                </option>

                                <?php $__currentLoopData = $savedAddresses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $address): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option
                                        value="<?php echo e($address->id); ?>"
                                        data-recipient="<?php echo e($address->recipient); ?>"
                                        data-phone="<?php echo e($address->phone); ?>"
                                        data-district="<?php echo e($address->district); ?>"
                                        data-city="<?php echo e($address->city); ?>"
                                        data-address="<?php echo e($address->address_line); ?>"
                                    >
                                        <?php echo e($address->label); ?> · <?php echo e($address->city); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </label>
                    <?php endif; ?>

                    <div class="sf-fields">
                        <label>
                            <?php echo e(t('Name', 'নাম')); ?> <em>*</em>
                            <input
                                type="text"
                                name="customer_name"
                                required
                                maxlength="255"
                                value="<?php echo e(old('customer_name', $checkoutCustomer?->name)); ?>"
                                placeholder="<?php echo e(t('Enter your name', 'আপনার নাম লিখুন')); ?>"
                            >
                        </label>

                        <label>
                            <?php echo e(t('Phone', 'ফোন')); ?> <em>*</em>
                            <input
                                type="tel"
                                name="customer_phone"
                                required
                                maxlength="40"
                                value="<?php echo e(old('customer_phone', $checkoutCustomer?->phone)); ?>"
                                placeholder="01XXXXXXXXX"
                            >
                        </label>

                        <label>
                            <?php echo e(t('Email', 'ইমেইল')); ?>

                            <input
                                type="email"
                                name="customer_email"
                                maxlength="255"
                                value="<?php echo e(old('customer_email', $checkoutCustomer?->email)); ?>"
                                placeholder="name@example.com"
                            >
                        </label>

                        <label>
                            <?php echo e(t('Emergency Number', 'বিকল্প নম্বর')); ?>

                            <input
                                type="tel"
                                name="emergency_phone"
                                maxlength="40"
                                value="<?php echo e(old('emergency_phone')); ?>"
                                placeholder="01XXXXXXXXX"
                            >
                        </label>

                        <label>
                            <?php echo e(t('District', 'জেলা')); ?> <em>*</em>
                            <input
                                type="text"
                                name="district"
                                required
                                maxlength="100"
                                value="<?php echo e(old('district')); ?>"
                                placeholder="<?php echo e(t('Enter district', 'জেলা লিখুন')); ?>"
                            >
                        </label>

                        <label>
                            <?php echo e(t('City / Area', 'শহর / এলাকা')); ?> <em>*</em>
                            <input
                                type="text"
                                name="city"
                                required
                                maxlength="100"
                                value="<?php echo e(old('city')); ?>"
                                placeholder="<?php echo e(t('Enter city', 'শহর লিখুন')); ?>"
                            >
                        </label>

                        <label>
                            <?php echo e(t('Address', 'ঠিকানা')); ?> <em>*</em>
                            <input
                                type="text"
                                name="address_line"
                                required
                                maxlength="1400"
                                value="<?php echo e(old('address_line')); ?>"
                                placeholder="<?php echo e(t('House, road and area', 'বাড়ি, রাস্তা এবং এলাকা')); ?>"
                            >
                        </label>

                        <label>
                            <?php echo e(t('Delivery Method', 'ডেলিভারি পদ্ধতি')); ?> <em>*</em>

                            <select
                                id="sf-shipping"
                                name="shipping_method_id"
                                <?php if($shippings->isNotEmpty()): ?> required <?php endif; ?>
                            >
                                <option value="">
                                    <?php echo e($shippings->isEmpty()
                                        ? t('Arrange delivery later', 'ডেলিভারি পরে নির্ধারণ করুন')
                                        : t('Select delivery method', 'ডেলিভারি পদ্ধতি বেছে নিন')); ?>

                                </option>

                                <?php $__currentLoopData = $shippings; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $method): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option
                                        value="<?php echo e($method->id); ?>"
                                        data-charge="<?php echo e($method->charge); ?>"
                                        <?php if((int) old('shipping_method_id') === (int) $method->id): echo 'selected'; endif; ?>
                                    >
                                        <?php echo e($method->name); ?> · ৳<?php echo e(number_format($method->charge, 2)); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </label>
                    </div>

                    <label>
                        <?php echo e(t('Note', 'নোট')); ?>

                        <textarea
                            name="customer_note"
                            rows="3"
                            maxlength="450"
                            placeholder="<?php echo e(t('Optional order notes', 'অর্ডার সংক্রান্ত নোট (ঐচ্ছিক)')); ?>"
                        ><?php echo e(old('customer_note')); ?></textarea>
                    </label>

                    <input
                        type="hidden"
                        name="customer_address"
                        id="sf-full-address"
                        value="<?php echo e(old('customer_address')); ?>"
                    >
                </section>

                <section class="sf-panel sf-cart-preview-panel">
                    <h2><?php echo e(t('Order Items', 'অর্ডারের পণ্য')); ?></h2>

                    <div id="sf-checkout-items"></div>

                    <p id="sf-cart-empty" class="sf-empty" hidden>
                        <?php echo e(t('No items selected.', 'কোনো পণ্য নির্বাচন করা হয়নি।')); ?>

                        <a href="<?php echo e(route('business.customer.cart')); ?>">
                            <?php echo e(t('Go to Cart', 'কার্টে যান')); ?>

                        </a>
                    </p>
                </section>
            </div>

            <aside class="sf-panel sf-checkout-summary">
                <h2><?php echo e(t('Order Summary', 'অর্ডারের হিসাব')); ?></h2>

                <div class="sf-summary">
                    <div>
                        <span><?php echo e(t('Total Product Price', 'মোট পণ্যের মূল্য')); ?></span>
                        <b id="sf-subtotal">৳ 0.00</b>
                    </div>

                    <div>
                        <span><?php echo e(t('Coupon Discount', 'কুপন ছাড়')); ?></span>
                        <b id="sf-coupon-discount">৳ 0.00</b>
                    </div>

                    <div>
                        <span><?php echo e(t('Shipping & Courier Charges', 'ডেলিভারি চার্জ')); ?></span>
                        <b id="sf-delivery">৳ 0.00</b>
                    </div>

                    <div class="sf-summary-total">
                        <span><?php echo e(t('Grand Price', 'সর্বমোট')); ?></span>
                        <b id="sf-est-total">৳ 0.00</b>
                    </div>
                </div>

                <div class="sf-shipping-note">
                    <?php echo e(t(
                        'Your payment amount is confirmed when you place the order.',
                        'অর্ডার দেওয়ার সময় চূড়ান্ত মূল্য নিশ্চিত হবে।'
                    )); ?>

                </div>

                <div class="sf-payment-choice">
                    <strong><?php echo e(t('Payment Method', 'পেমেন্ট পদ্ধতি')); ?></strong>

                    <label>
                        <input
                            type="radio"
                            name="payment_choice"
                            value="cod"
                            <?php if(old('payment_choice', 'cod') !== 'sslcommerz' || !$onlinePaymentEnabled): echo 'checked'; endif; ?>
                        >
                        <?php echo e(t('Cash on Delivery', 'ক্যাশ অন ডেলিভারি')); ?>

                    </label>

                    <?php if($onlinePaymentEnabled): ?>
                        <label>
                            <input
                                type="radio"
                                name="payment_choice"
                                value="sslcommerz"
                                <?php if(old('payment_choice') === 'sslcommerz'): echo 'checked'; endif; ?>
                            >
                            <?php echo e(t('Pay Online', 'অনলাইনে পরিশোধ')); ?>

                        </label>
                    <?php endif; ?>
                </div>

                <div class="sf-coupon">
                    <input
                        type="text"
                        name="coupon_code"
                        maxlength="50"
                        placeholder="<?php echo e(t('Coupon Code', 'কুপন কোড')); ?>"
                        value="<?php echo e(old('coupon_code')); ?>"
                    >

                    <button type="button" id="sf-apply-coupon">
                        <?php echo e(t('Apply', 'প্রয়োগ করুন')); ?>

                    </button>
                </div>

                <small id="sf-coupon-feedback" class="sf-hint" role="status"></small>

                <button
                    id="sf-place-order"
                    class="sf-btn sf-checkout-btn"
                    type="submit"
                >
                    <?php echo e(t('Place order', 'অর্ডার নিশ্চিত করুন')); ?>

                </button>
            </aside>
        </div>
    </form>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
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
<?php $__env->stopPush(); ?>

<?php echo $__env->make('public.business.public.ecommerce.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas\resources\views/public/business/public/ecommerce/checkout/place-order.blade.php ENDPATH**/ ?>
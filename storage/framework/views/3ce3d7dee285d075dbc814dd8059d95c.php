<?php
    $amount = static fn ($value) => '৳'.number_format((float) $value, 2);
?>
<dl class="op-totals" aria-label="<?php echo e(t('Order totals', 'অর্ডারের হিসাব')); ?>">
    <div class="op-total-row"><dt><?php echo e(t('Subtotal', 'উপমোট')); ?></dt><dd><?php echo e($amount($order->subtotal)); ?></dd></div>
    <div class="op-total-row"><dt><?php echo e(t('Discount', 'ছাড়')); ?></dt><dd><?php echo e($amount($order->discount)); ?></dd></div>
    <div class="op-total-row"><dt><?php echo e(t('Delivery charge', 'ডেলিভারি চার্জ')); ?></dt><dd><?php echo e($amount($order->shipping)); ?></dd></div>
    <div class="op-total-row"><dt><?php echo e(t('Tax / VAT', 'কর / ভ্যাট')); ?><small class="op-tax-note"><?php echo e(t('Included if applicable', 'প্রযোজ্য ক্ষেত্রে মূল্যে অন্তর্ভুক্ত')); ?></small></dt><dd><?php echo e($amount($order->tax)); ?></dd></div>
    <div class="op-total-row op-total-grand"><dt><?php echo e($printMeta['provisional'] ? t('Provisional total', 'প্রাথমিক মোট') : t('Total', 'মোট')); ?></dt><dd><?php echo e($amount($order->total)); ?></dd></div>
    <?php if (! ($printMeta['provisional'])): ?>
        <div class="op-total-row"><dt><?php echo e(t('Collected', 'আদায়কৃত')); ?></dt><dd><?php echo e($amount($order->paid)); ?></dd></div>
        <?php if((float) $order->credited > 0): ?><div class="op-total-row"><dt><?php echo e(t('Return credit', 'রিটার্ন সমন্বয়')); ?></dt><dd><?php echo e($amount($order->credited)); ?></dd></div><?php endif; ?>
        <?php if($printMeta['refunded'] > 0): ?><div class="op-total-row"><dt><?php echo e(t('Refunded', 'টাকা ফেরত দেওয়া হয়েছে')); ?></dt><dd><?php echo e($amount($printMeta['refunded'])); ?></dd></div><?php endif; ?>
        <div class="op-total-row op-total-due"><dt><?php echo e(t('Due', 'বকেয়া')); ?></dt><dd><?php echo e($amount($printMeta['due'])); ?></dd></div>
        <?php if($printMeta['creditBalance'] > 0): ?><div class="op-total-row"><dt><?php echo e(t('Remaining credit', 'অবশিষ্ট ক্রেডিট')); ?></dt><dd><?php echo e($amount($printMeta['creditBalance'])); ?></dd></div><?php endif; ?>
        <?php if($document === 'bill' && !$printMeta['cancelled'] && (float) $order->restaurant_tendered > 0): ?>
            <div class="op-total-row"><dt><?php echo e(t('Tendered', 'গৃহীত টাকা')); ?></dt><dd><?php echo e($amount($order->restaurant_tendered)); ?></dd></div>
            <div class="op-total-row"><dt><?php echo e(t('Change', 'ভাংতি ফেরত')); ?></dt><dd><?php echo e($amount($order->restaurant_change)); ?></dd></div>
        <?php endif; ?>
    <?php endif; ?>
</dl>
<?php if(!$printMeta['provisional'] && ((float) $order->credited > 0 || $printMeta['refunded'] > 0)): ?>
    <p class="op-totals-note"><?php echo e(t('Collected is the original payment total. Return credit and refunds are shown separately.', 'আদায়কৃত অর্থে মূল পেমেন্টের মোট পরিমাণ দেখানো হয়েছে। রিটার্ন সমন্বয় ও টাকা ফেরত আলাদাভাবে দেখানো হয়েছে।')); ?></p>
<?php endif; ?>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\print\totals.blade.php ENDPATH**/ ?>
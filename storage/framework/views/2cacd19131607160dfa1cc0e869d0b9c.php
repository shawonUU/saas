<?php
    $documentTitle = t('Invoice', 'ইনভয়েস');
    $amount = static fn ($value) => '৳'.number_format((float) $value, 2);
    $quantity = static fn ($value) => rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
?>


<?php $__env->startSection('document'); ?>
    <header class="op-letterhead">
        <?php echo $__env->make('public.business.admin.sales.orders.print.brand', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        <div class="op-document-heading">
            <h1><?php echo e($documentTitle); ?></h1>
            <p class="op-label"><?php echo e(t('Order reference', 'অর্ডার নম্বর')); ?></p>
            <div class="op-reference"><?php echo e($order->order_no); ?></div>
            <p><span class="op-muted"><?php echo e(t('Order date', 'অর্ডারের তারিখ')); ?></span><br><?php echo e($printMeta['orderDate']); ?></p>
        </div>
    </header>

    <?php echo $__env->make('public.business.admin.sales.orders.print.status', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <section class="op-meta-grid">
        <div class="op-recipient">
            <h2 class="op-section-title"><?php echo e(t('Bill to', 'যার নামে বিল')); ?></h2>
            <p class="op-customer-name"><?php echo e($order->customer_name ?: t('Walk-in customer', 'সাধারণ গ্রাহক')); ?></p>
            <?php if($order->customer_phone): ?><p><?php echo e($order->customer_phone); ?></p><?php endif; ?>
            <?php if($order->customer_email): ?><p><?php echo e($order->customer_email); ?></p><?php endif; ?>
            <?php if($order->customer_address): ?><p class="op-pre"><?php echo e($order->customer_address); ?></p><?php endif; ?>
        </div>
        <dl class="op-meta">
            <div><dt><?php echo e(t('Channel', 'চ্যানেল')); ?></dt><dd><?php echo e($printMeta['channelLabel']); ?></dd></div>
            <div><dt><?php echo e(t('Service', 'সেবার ধরন')); ?></dt><dd><?php echo e($printMeta['serviceLabel']); ?></dd></div>
            <?php if($printMeta['warehouseName']): ?><div><dt><?php echo e(t('Warehouse', 'গুদাম')); ?></dt><dd><?php echo e($printMeta['warehouseName']); ?></dd></div><?php endif; ?>
            <?php if($order->service_type === 'delivery' || $order->channel === 'online'): ?><div><dt><?php echo e(t('Delivery status', 'ডেলিভারির অবস্থা')); ?></dt><dd><?php echo e($printMeta['deliveryLabel']); ?></dd></div><?php endif; ?>
        </dl>
    </section>

    <table class="op-items">
        <thead>
            <tr class="op-table-reference"><th colspan="5"><?php echo e($business->name); ?> · <?php echo e($documentTitle); ?> · <?php echo e($order->order_no); ?></th></tr>
            <tr><th class="op-number-col"><?php echo e(t('No.', 'নং')); ?></th><th><?php echo e(t('Description', 'পণ্যের বিবরণ')); ?></th><th class="op-quantity-col"><?php echo e(t('Qty', 'পরিমাণ')); ?></th><th class="op-price-col"><?php echo e(t('Unit price', 'একক মূল্য')); ?></th><th class="op-amount-col"><?php echo e(t('Amount', 'মূল্য')); ?></th></tr>
        </thead>
        <tbody>
            <?php $__empty_1 = true; $__currentLoopData = $order->items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <tr>
                    <td class="op-number-col"><?php echo e($loop->iteration); ?></td>
                    <td><?php echo $__env->make('public.business.admin.sales.orders.print.item-description', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><div class="op-item-detail op-mobile-price"><?php echo e(t('Unit price', 'একক মূল্য')); ?>: <?php echo e($amount($item->price)); ?></div></td>
                    <td class="op-quantity-col"><?php echo e($quantity($item->quantity)); ?><?php if((float) $item->returned_quantity > 0): ?><small class="op-returned"><?php echo e(t('Returned', 'ফেরত')); ?>: <?php echo e($quantity($item->returned_quantity)); ?></small><?php endif; ?></td>
                    <td class="op-price-col"><?php echo e($amount($item->price)); ?></td>
                    <td class="op-amount-col"><?php echo e($amount($item->line_total)); ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <tr><td class="op-empty" colspan="5"><?php echo e(t('No active order items.', 'অর্ডারে কোনো সক্রিয় পণ্য নেই।')); ?></td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <section class="op-summary-grid">
        <div>
            <p class="op-summary-note"><?php echo e(t('Total quantity', 'মোট পরিমাণ')); ?>: <strong><?php echo e($quantity($printMeta['totalQuantity'])); ?></strong><?php if($printMeta['returnedQuantity'] > 0): ?><br><?php echo e(t('Returned quantity', 'ফেরত পরিমাণ')); ?>: <strong><?php echo e($quantity($printMeta['returnedQuantity'])); ?></strong><?php endif; ?></p>
            <?php if($printMeta['returnedQuantity'] > 0): ?><p class="op-summary-note"><?php echo e(t('Original quantities and invoice amounts are retained. Returns are shown separately.', 'মূল পরিমাণ ও ইনভয়েসের মূল্য অপরিবর্তিত রাখা হয়েছে। রিটার্ন আলাদাভাবে দেখানো হয়েছে।')); ?></p><?php endif; ?>
            <?php if($order->delivery_instructions): ?><div class="op-instructions"><h2><?php echo e(t('Delivery instructions', 'ডেলিভারির নির্দেশনা')); ?></h2><p class="op-pre"><?php echo e($order->delivery_instructions); ?></p></div><?php endif; ?>
        </div>
        <div><?php echo $__env->make('public.business.admin.sales.orders.print.totals', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></div>
    </section>

    <div class="op-signatures op-signatures-two">
        <div class="op-signature"><?php echo e(t('Customer signature', 'গ্রাহকের স্বাক্ষর')); ?></div>
        <div class="op-signature"><?php echo e(t('Authorized signature', 'অনুমোদনকারীর স্বাক্ষর')); ?></div>
    </div>
    <footer class="op-document-footer"><p><?php echo e(t('Thank you for your order.', 'আপনার অর্ডারের জন্য ধন্যবাদ।')); ?></p><p><?php echo e(t('Order reference', 'অর্ডার নম্বর')); ?>: <?php echo e($order->order_no); ?></p></footer>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.sales.orders.print.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\print\invoice.blade.php ENDPATH**/ ?>
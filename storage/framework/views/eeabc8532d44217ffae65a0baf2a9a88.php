<?php
    $documentTitle = t('Bill', 'বিল');
    $amount = static fn ($value) => number_format((float) $value, 2);
    $quantity = static fn ($value) => rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
?>


<?php $__env->startSection('document'); ?>
    <header class="op-letterhead"><?php echo $__env->make('public.business.admin.sales.orders.print.brand', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></header>
    <h1 class="op-bill-title"><?php echo e($documentTitle); ?></h1>
    <p class="op-bill-reference"><strong><?php echo e($order->order_no); ?></strong></p>
    <?php echo $__env->make('public.business.admin.sales.orders.print.status', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <dl class="op-meta">
        <div><dt><?php echo e(t('Date', 'তারিখ')); ?></dt><dd><?php echo e($printMeta['orderDate']); ?></dd></div>
        <div><dt><?php echo e(t('Channel', 'চ্যানেল')); ?></dt><dd><?php echo e($printMeta['channelLabel']); ?></dd></div>
        <div><dt><?php echo e(t('Service', 'সেবার ধরন')); ?></dt><dd><?php echo e($printMeta['serviceLabel']); ?></dd></div>
        <?php if($order->order_type === 'restaurant'): ?>
            <?php if($printMeta['restaurantTableName']): ?><div><dt><?php echo e(t('Table', 'টেবিল')); ?></dt><dd><?php echo e($printMeta['restaurantTableName']); ?></dd></div><?php endif; ?>
            <?php if($printMeta['guestCount'] > 0): ?><div><dt><?php echo e(t('Guests', 'অতিথি')); ?></dt><dd><?php echo e($printMeta['guestCount']); ?></dd></div><?php endif; ?>
        <?php endif; ?>
        <?php if($printMeta['warehouseName']): ?><div><dt><?php echo e(t('Warehouse', 'গুদাম')); ?></dt><dd><?php echo e($printMeta['warehouseName']); ?></dd></div><?php endif; ?>
    </dl>
    <div class="op-bill-customer">
        <p><strong><?php echo e($order->customer_name ?: t('Walk-in customer', 'সাধারণ গ্রাহক')); ?></strong></p>
        <?php if($order->customer_phone): ?><p><?php echo e($order->customer_phone); ?></p><?php endif; ?>
        <?php if($order->customer_address): ?><p class="op-pre"><?php echo e($order->customer_address); ?></p><?php endif; ?>
    </div>
    <table class="op-items">
        <thead><tr><th><?php echo e(t('Item', 'পণ্য')); ?></th><th class="op-quantity-col"><?php echo e(t('Qty', 'পরিমাণ')); ?></th><th class="op-amount-col"><?php echo e(t('Amount', 'মূল্য')); ?> (৳)</th></tr></thead>
        <tbody>
            <?php $__empty_1 = true; $__currentLoopData = $order->items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <tr>
                    <td><?php echo $__env->make('public.business.admin.sales.orders.print.item-description', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><div class="op-item-detail"><?php echo e(t('Each', 'প্রতি')); ?>: ৳<?php echo e($amount($item->price)); ?></div></td>
                    <td class="op-quantity-col"><?php echo e($quantity($item->quantity)); ?><?php if((float) $item->returned_quantity > 0): ?><small class="op-returned"><?php echo e(t('Returned', 'ফেরত')); ?>: <?php echo e($quantity($item->returned_quantity)); ?></small><?php endif; ?></td>
                    <td class="op-amount-col"><?php echo e($amount($item->line_total)); ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <tr><td class="op-empty" colspan="3"><?php echo e(t('No active order items.', 'অর্ডারে কোনো সক্রিয় পণ্য নেই।')); ?></td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    <?php echo $__env->make('public.business.admin.sales.orders.print.totals', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php if($printMeta['returnedQuantity'] > 0): ?><p class="op-totals-note"><?php echo e(t('Original quantities are retained; returned units are shown separately.', 'মূল পরিমাণ অপরিবর্তিত; ফেরত পণ্যের পরিমাণ আলাদাভাবে দেখানো হয়েছে।')); ?></p><?php endif; ?>
    <?php if($order->delivery_instructions): ?><div class="op-instructions"><h2><?php echo e(t('Delivery instructions', 'ডেলিভারির নির্দেশনা')); ?></h2><p class="op-pre"><?php echo e($order->delivery_instructions); ?></p></div><?php endif; ?>
    <footer class="op-document-footer"><p><?php echo e(t('Thank you for your order.', 'আপনার অর্ডারের জন্য ধন্যবাদ।')); ?></p><p><?php echo e($order->order_no); ?></p></footer>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.sales.orders.print.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\print\bill.blade.php ENDPATH**/ ?>
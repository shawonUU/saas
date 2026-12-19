<?php
    $documentTitle = t('Delivery Challan', 'ডেলিভারি চালান');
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
            <h2 class="op-section-title"><?php echo e(t('Deliver to', 'প্রাপকের ঠিকানা')); ?></h2>
            <p class="op-customer-name"><?php echo e($order->customer_name ?: t('Walk-in customer', 'সাধারণ গ্রাহক')); ?></p>
            <?php if($order->customer_phone): ?><p><?php echo e($order->customer_phone); ?></p><?php endif; ?>
            <?php if($order->customer_address): ?><p class="op-pre"><?php echo e($order->customer_address); ?></p><?php else: ?><p class="op-muted"><?php echo e(t('Address not recorded', 'ঠিকানা সংরক্ষিত নেই')); ?></p><?php endif; ?>
        </div>
        <dl class="op-meta">
            <div><dt><?php echo e(t('Channel', 'চ্যানেল')); ?></dt><dd><?php echo e($printMeta['channelLabel']); ?></dd></div>
            <div><dt><?php echo e(t('Service', 'সেবার ধরন')); ?></dt><dd><?php echo e($printMeta['serviceLabel']); ?></dd></div>
            <?php if($printMeta['warehouseName']): ?><div><dt><?php echo e(t('Dispatch from', 'পাঠানোর গুদাম')); ?></dt><dd><?php echo e($printMeta['warehouseName']); ?></dd></div><?php endif; ?>
            <div><dt><?php echo e(t('Delivery status', 'ডেলিভারির অবস্থা')); ?></dt><dd><?php echo e($printMeta['deliveryLabel']); ?></dd></div>
            <?php if($order->dispatched_at): ?><div><dt><?php echo e(t('Dispatched', 'পাঠানোর তারিখ')); ?></dt><dd><?php echo e($order->dispatched_at->format('d M Y, h:i A')); ?></dd></div><?php endif; ?>
            <?php if($order->delivered_at): ?><div><dt><?php echo e(t('Delivered', 'পৌঁছানোর তারিখ')); ?></dt><dd><?php echo e($order->delivered_at->format('d M Y, h:i A')); ?></dd></div><?php endif; ?>
        </dl>
    </section>

    <table class="op-items">
        <thead>
            <tr class="op-table-reference"><th colspan="3"><?php echo e($business->name); ?> · <?php echo e($documentTitle); ?> · <?php echo e($order->order_no); ?></th></tr>
            <tr><th class="op-number-col"><?php echo e(t('No.', 'নং')); ?></th><th><?php echo e(t('Description', 'পণ্যের বিবরণ')); ?></th><th class="op-challan-quantity"><?php echo e(t('Order quantity', 'অর্ডারের পরিমাণ')); ?></th></tr>
        </thead>
        <tbody>
            <?php $__empty_1 = true; $__currentLoopData = $order->items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <tr>
                    <td class="op-number-col"><?php echo e($loop->iteration); ?></td>
                    <td><?php echo $__env->make('public.business.admin.sales.orders.print.item-description', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></td>
                    <td class="op-challan-quantity"><?php echo e($quantity($item->quantity)); ?><?php if((float) $item->returned_quantity > 0): ?><small class="op-returned"><?php echo e(t('Returned', 'ফেরত')); ?>: <?php echo e($quantity($item->returned_quantity)); ?></small><?php endif; ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <tr><td class="op-empty" colspan="3"><?php echo e(t('No active order items.', 'অর্ডারে কোনো সক্রিয় পণ্য নেই।')); ?></td></tr>
            <?php endif; ?>
        </tbody>
        <tfoot><tr><td colspan="2"><?php echo e(t('Total quantity', 'মোট পরিমাণ')); ?></td><td class="op-challan-quantity"><?php echo e($quantity($printMeta['totalQuantity'])); ?><?php if($printMeta['returnedQuantity'] > 0): ?><small class="op-returned"><?php echo e(t('Returned', 'ফেরত')); ?>: <?php echo e($quantity($printMeta['returnedQuantity'])); ?></small><?php endif; ?></td></tr></tfoot>
    </table>
    <?php if($printMeta['returnedQuantity'] > 0): ?><p class="op-summary-note"><?php echo e(t('This copy retains the original order quantities. Returned units are listed separately.', 'এই কপিতে মূল অর্ডারের পরিমাণ দেখানো হয়েছে। ফেরত পণ্যের পরিমাণ আলাদাভাবে উল্লেখ আছে।')); ?></p><?php endif; ?>

    <section class="op-delivery-grid">
        <div>
            <h2 class="op-section-title"><?php echo e(t('Courier / rider', 'কুরিয়ার / রাইডার')); ?></h2>
            <?php if($order->delivery_method === 'own_rider'): ?>
                <p><strong><?php echo e($order->rider_name ?: t('Not assigned', 'নির্ধারিত হয়নি')); ?></strong></p>
                <?php if($order->rider_phone): ?><p><?php echo e($order->rider_phone); ?></p><?php endif; ?>
            <?php else: ?>
                <p><strong><?php echo e($order->courier_name ?: t('Not assigned', 'নির্ধারিত হয়নি')); ?></strong></p>
            <?php endif; ?>
        </div>
        <div>
            <h2 class="op-section-title"><?php echo e(t('Tracking number', 'ট্র্যাকিং নম্বর')); ?></h2>
            <p><?php echo e($order->tracking_number ?: '—'); ?></p>
        </div>
    </section>
    <?php if($order->delivery_instructions): ?><div class="op-instructions"><h2><?php echo e(t('Delivery instructions', 'ডেলিভারির নির্দেশনা')); ?></h2><p class="op-pre"><?php echo e($order->delivery_instructions); ?></p></div><?php endif; ?>

    <div class="op-signatures">
        <div class="op-signature"><?php echo e(t('Prepared by', 'প্রস্তুত করেছেন')); ?><small><?php echo e(t('Name & signature', 'নাম ও স্বাক্ষর')); ?></small></div>
        <div class="op-signature"><?php echo e(t('Dispatched by', 'পাঠিয়েছেন')); ?><small><?php echo e(t('Name & signature', 'নাম ও স্বাক্ষর')); ?></small></div>
        <div class="op-signature"><?php echo e(t('Received by', 'গ্রহণ করেছেন')); ?><small><?php echo e(t('Name, signature & date', 'নাম, স্বাক্ষর ও তারিখ')); ?></small></div>
    </div>
    <footer class="op-document-footer"><p><?php echo e(t('Please check the items and quantities before signing.', 'স্বাক্ষরের আগে পণ্য ও পরিমাণ মিলিয়ে নিন।')); ?></p><p><?php echo e(t('Order reference', 'অর্ডার নম্বর')); ?>: <?php echo e($order->order_no); ?></p></footer>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.sales.orders.print.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\print\challan.blade.php ENDPATH**/ ?>
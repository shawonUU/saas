<?php $__empty_1 = true; $__currentLoopData = $requests; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $record): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
<div class="ec-row">
    <div><strong><?php echo e($record->code); ?></strong><p><?php echo e($record->item?->name ?: t('Returned item','ফেরত পণ্য')); ?> · <?php echo e($record->quantity+0); ?></p><p class="ec-muted"><?php echo e($record->reason); ?></p>
        <?php if($record->admin_note): ?><p><?php echo e($record->admin_note); ?></p><?php endif; ?>
        <?php if($record->status==='pending' && $record->sale_return_id): ?><p class="ec-muted"><?php echo e(t('Goods received. Return approval is in progress.','পণ্য গ্রহণ করা হয়েছে। রিটার্নের অনুমোদন প্রক্রিয়া চলছে।')); ?></p><?php endif; ?>
        <?php if($record->status==='posted' && $record->saleReturn): ?>
            <p><?php echo e(t('Credit processed','সমন্বয় হয়েছে')); ?>: ৳<?php echo e(number_format($record->saleReturn->amount,2)); ?> · <?php echo e(t('Refund paid','টাকা ফেরত দেওয়া হয়েছে')); ?>: ৳<?php echo e(number_format($record->saleReturn->refunded,2)); ?></p>
        <?php endif; ?>
        <a href="<?php echo e(route('business.customer.orders.show',['order'=>$record->order_id])); ?>"><?php echo e(t('View order','অর্ডার দেখুন')); ?> →</a>
    </div>
    <?php echo $__env->make('public.business.public.ecommerce.account.status',['status'=>$record->status], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><p><?php echo e(t('No return requests.','কোনো রিটার্ন অনুরোধ নেই।')); ?></p><?php endif; ?>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\public\ecommerce\account\return-list.blade.php ENDPATH**/ ?>
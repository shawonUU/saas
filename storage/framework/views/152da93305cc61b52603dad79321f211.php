<div class="dlv-mobile-summary">
 <?php if($showCustomer??true): ?><span class="dlv-person"><?php echo e($record->customer_name ?: t('No name','নাম নেই')); ?></span><?php endif; ?>
 <?php if($record->customer_phone): ?><span class="dlv-meta"><?php echo e($record->customer_phone); ?></span><?php endif; ?>
 <span><span class="dlv-badge" data-state="<?php echo e($record->delivery_status); ?>"><?php echo e(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::label($record->delivery_status)); ?></span></span>
 <dl class="dlv-mobile-totals">
  <div><dt><?php echo e(t('Order total','অর্ডারের মোট')); ?></dt><dd><?php echo e(number_format((float)$record->total,2)); ?></dd></div>
  <div><dt><?php echo e(t('Outstanding','বকেয়া')); ?></dt><dd><?php echo e(number_format(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::due($record),2)); ?></dd></div>
  <?php if($showReceipts??false): ?>
   <div><dt><?php echo e(t('Received','আদায়')); ?></dt><dd><?php echo e(number_format((float)$record->paid,2)); ?></dd></div>
   <div><dt><?php echo e(t('Return credit','রিটার্ন ক্রেডিট')); ?></dt><dd><?php echo e(number_format((float)$record->credited,2)); ?></dd></div>
  <?php endif; ?>
 </dl>
</div>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\logistics\delivery\delivery-list\mobile-summary.blade.php ENDPATH**/ ?>
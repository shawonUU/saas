<?php $__env->startSection('content'); ?>
<div class="ret-page listui-page"><?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content"><div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow"><?php echo e(t('Accounts & Finance','হিসাব ও ফাইন্যান্স')); ?> / <?php echo e(t('Gateway Settlements','গেটওয়ে সেটেলমেন্ট')); ?></div><h1><?php echo e(t('Gateway Bank Reconciliation','গেটওয়ে ব্যাংক মিল')); ?></h1></div></div>
<?php if(session('success')): ?><div class="ret-toast"><?php echo e(session('success')); ?></div><?php endif; ?>
<?php if($errors->any()): ?><div class="ret-error"><?php echo e($errors->first()); ?></div><?php endif; ?>
<div class="ret-card"><p class="ret-help"><?php echo e(t('Verified payments remain in Gateway Clearing until settled against the bank. Enter the actual gateway fee and bank deposit reference.','যাচাইকৃত পেমেন্ট ব্যাংকে জমা না হওয়া পর্যন্ত Gateway Clearing-এ থাকে। প্রকৃত ফি ও ব্যাংক রেফারেন্স দিয়ে মিল করুন।')); ?></p></div>
<?php $columns=['tran_id'=>'Reference','order_id'=>'Order','amount'=>'Amount','fee'=>'Fee','settled_at'=>'Date'];$rowActions='public.business.admin.retail._rows.gateway_settlements'; ?>
<?php echo $__env->make('public.business.admin.retail._table', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</main></div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/retail/gateway_settlements/index.blade.php ENDPATH**/ ?>
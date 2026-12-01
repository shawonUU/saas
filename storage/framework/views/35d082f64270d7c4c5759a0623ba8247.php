<?php $__env->startSection('content'); ?>
<div class="ret-page listui-page">
<?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.shared.list-ui.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow"><?php echo e(t('Sales','বিক্রয়')); ?> / <?php echo e(t('Sales Returns','বিক্রয় ফেরত')); ?></div><h1><?php echo e(t('Sales Returns','বিক্রয় রিটার্ন')); ?></h1><p><?php echo e(t('Business workspace','বিজনেস ওয়ার্কস্পেস')); ?></p></div></div>
<?php if(session('success')): ?><div class="ret-toast"><?php echo e(session('success')); ?></div><?php endif; ?>
<?php if($errors->any()): ?><div class="ret-error"><?php echo e($errors->first()); ?></div><?php endif; ?>
<?php $columns=['order_id'=>'Order ID','amount'=>'Credit Amount','refunded'=>'Refunded','reason'=>'Reason','created_at'=>'Date']; ?>
<div class="ret-toolbar"><a class="ret-btn" href="<?php echo e(route('business.admin.sales.returns.new-return.create')); ?>">+ <?php echo e(t('Open / New','খুলুন / নতুন')); ?></a></div>
<div class="listui-add"><button type="button" class="ret-btn" data-listui-open="listui-create">+ <?php echo e(t('Post Refund','রিফান্ড পোস্ট')); ?></button></div>
<div class="listui-overlay" id="listui-create" data-listui-modal <?php if($errors->any()): ?> data-listui-reopen="1" <?php endif; ?> hidden>
 <div class="listui-dialog" role="dialog" aria-modal="true" aria-labelledby="listui-create-title" tabindex="-1">
  <div class="listui-dialog-head"><h2 id="listui-create-title"><?php echo e(t('Post Refund','রিফান্ড পোস্ট')); ?></h2><button type="button" class="listui-dialog-close" data-listui-close aria-label="<?php echo e(t('Close','বন্ধ')); ?>">×</button></div>
  <div class="listui-dialog-body"><form method="POST" action="<?php echo e(route('business.admin.sales.returns.return-list.refund')); ?>"><?php echo csrf_field(); ?><div class="ret-grid"><div class="ret-field"><label><?php echo e(t('Return ID','রিটার্ন আইডি')); ?></label><input class="ret-input" name="return_id" type="number" required min="1"></div><div class="ret-field"><label><?php echo e(t('Amount','পরিমাণ')); ?></label><input class="ret-input" name="amount" type="number" required min=".01" step=".01"></div><div class="ret-field"><label><?php echo e(t('Payment Method','পেমেন্ট পদ্ধতি')); ?></label><select class="ret-input" name="method"><option value="cash">Cash</option><option value="bank">Bank</option></select></div><div class="ret-field"><label><?php echo e(t('Reference','রেফারেন্স')); ?></label><input class="ret-input" name="reference_no"></div></div><button class="ret-btn" style="margin-top:14px"><?php echo e(t('Post Refund','রিফান্ড পোস্ট')); ?></button></form></div>
 </div>
</div><?php echo $__env->make('public.business.admin.retail._table', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</main></div>
<?php echo $__env->make('public.business.admin.shared.list-ui.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/retail/returns/index.blade.php ENDPATH**/ ?>
<?php $__env->startSection('content'); ?>
<div class="ret-page listui-page">
<?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><h1><?php echo e(t('Product Management','পণ্য ব্যবস্থাপনা')); ?></h1><p><?php echo e(t('Business workspace','বিজনেস ওয়ার্কস্পেস')); ?></p></div><div class="ret-actions"><a class="ret-btn alt" href="<?php echo e(route('business.admin.dashboard')); ?>"><?php echo e(t('Dashboard','ড্যাশবোর্ড')); ?></a></div></div>
<?php if(session('success')): ?><div class="ret-toast"><?php echo e(session('success')); ?></div><?php endif; ?>
<?php if($errors->any()): ?><div class="ret-error"><?php echo e($errors->first()); ?></div><?php endif; ?>
<?php $columns=['sku'=>'SKU','barcode'=>t('Barcode','বারকোড'),'name'=>'Name','price'=>'Base Price','cost'=>'Cost','is_active'=>'Active','created_at'=>'Created']; ?>
<div class="ret-toolbar"><a class="ret-btn alt" href="<?php echo e(route('business.admin.configurations.products.branch-settings.index')); ?>"><?php echo e(t('Branch prices & availability','শাখার মূল্য ও পণ্যের প্রাপ্যতা')); ?></a><a class="ret-btn" href="<?php echo e(route('business.admin.configurations.products.create')); ?>">+ <?php echo e(t('Open / New','খুলুন / নতুন')); ?></a></div>
<?php $rowActions='public.business.admin.retail._rows.products_edit'; ?>
<?php echo $__env->make('public.business.admin.configurations.approval.catalog-pending', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.retail._table', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</main></div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/configurations/products/manage/index.blade.php ENDPATH**/ ?>
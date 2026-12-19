<?php ($title = t('Restaurant POS', 'রেস্টুরেন্ট পস')); ?>

<?php $__env->startPush('styles'); ?>
    <?php echo $__env->make('public.business.admin.sales.restaurant-pos.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopPush(); ?>

<?php $__env->startSection('content'); ?>
<div class="business-admin-shell restaurant-pos-page" id="restaurant-pos-shell">
    <?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div class="ws-sidebar-overlay" data-ws-sidebar-overlay aria-hidden="true"></div>
    <?php echo $__env->yieldContent('restaurant-pos-content'); ?>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\restaurant-pos\layout.blade.php ENDPATH**/ ?>
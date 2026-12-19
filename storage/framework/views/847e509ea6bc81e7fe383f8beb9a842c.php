<?php $__env->startPush('styles'); ?>
<?php echo $__env->make('public.business.admin.configurations._workspace_styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
<div class="workspace-layout">
    <?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
    <main class="workspace-content" style="padding:24px">
        <div class="ws-toolbar"><div><small><?php echo e(navName($module)); ?> / <?php echo e(navName($menu)); ?></small><h1><?php echo e(navName($child ?? $menu)); ?></h1></div></div>
        <section class="ws-panel"><h2><?php echo e(navName($child ?? $menu)); ?></h2><p><?php echo e(t('This menu is assigned and access-checked. Its business functionality has not been built in this project yet.','এই মেনুর অ্যাক্সেস যাচাই করা হয়েছে। এই প্রজেক্টে পেজটির ব্যবসায়িক ফাংশন এখনো তৈরি হয়নি।')); ?></p><a class="ws-button" href="<?php echo e(route('business.admin.dashboard',['business'=>$business->domain])); ?>"><?php echo e(t('Back to dashboard','ড্যাশবোর্ডে ফিরুন')); ?></a></section>
    </main>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/feature.blade.php ENDPATH**/ ?>
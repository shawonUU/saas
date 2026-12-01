<?php $__env->startSection('content'); ?>
<div class="aa-card"><h1><?php echo e(t('No access assigned','কোনো অ্যাক্সেস দেওয়া হয়নি')); ?></h1><p class="aa-muted"><?php echo e(t('Contact the Authority Super Admin for your role and module permissions.','আপনার রোল ও মডিউল অনুমতির জন্য সুপার অ্যাডমিনের সঙ্গে যোগাযোগ করুন।')); ?></p></div>
<?php $__env->stopSection(); ?>
<?php echo $__env->make('authority.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas\resources\views/authority/admin/no-access.blade.php ENDPATH**/ ?>
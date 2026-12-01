<?php $__env->startSection('content'); ?>
<div class="aa-page-head"><div><div class="aa-overline"><?php echo e(t('PLATFORM OVERVIEW','প্ল্যাটফর্ম সারাংশ')); ?></div><h1><?php echo e(t('Authority Dashboard','অথরিটি ড্যাশবোর্ড')); ?></h1><p><?php echo e(t('A clear view of the platform and the actions that need attention.','প্ল্যাটফর্মের বর্তমান অবস্থা ও প্রয়োজনীয় কাজ এক নজরে দেখুন।')); ?></p></div><span class="aa-status positive">● <?php echo e(t('Console active','কনসোল সক্রিয়')); ?></span></div>
<div class="aa-card aa-dashboard-hero"><h2><?php echo e(t('Your platform. One control center.','আপনার প্ল্যাটফর্ম, একটি কন্ট্রোল সেন্টার।')); ?></h2><p><?php echo e(t('Manage businesses, subscriptions, navigation and access without switching workspaces.','ব্যবসা, সাবস্ক্রিপশন, নেভিগেশন এবং অ্যাক্সেস একই জায়গায় নিয়ন্ত্রণ করুন।')); ?></p></div>
<div class="aa-grid cols-4">
<?php $__currentLoopData = [[t('Total businesses','মোট বিজনেস'),$businesses,'◈'],[t('Pending approval','অনুমোদনের অপেক্ষায়'),$pending,'◷'],[t('Business categories','বিজনেস ক্যাটাগরি'),$categories,'▦'],[t('Subscription plans','সাবস্ক্রিপশন প্ল্যান'),$plans,'✧']]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $stat): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<div class="aa-card aa-card-stat"><small><?php echo e($stat[0]); ?></small><strong><?php echo e(number_format($stat[1])); ?></strong><span class="aa-stat-glyph" aria-hidden="true"><?php echo e($stat[2]); ?></span></div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div>
<div class="aa-card aa-quick-card"><h2><?php echo e(t('Quick management','দ্রুত পরিচালনা')); ?></h2>
<?php $access=app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class);$me=auth('authority')->user(); ?>
<?php if($access->can($me,'businesses','directory')): ?><a class="aa-quick-link" href="<?php echo e(route('authority.admin.businesses.directory.index')); ?>"><span><?php echo e(t('Business Directory','বিজনেস তালিকা')); ?></span><span>↗</span></a><?php endif; ?>
<?php if($access->can($me,'businesses','subscriptions','plans')): ?><a class="aa-quick-link" href="<?php echo e(route('authority.admin.businesses.subscriptions.plans.index')); ?>"><span><?php echo e(t('Subscription Plans','সাবস্ক্রিপশন প্ল্যান')); ?></span><span>↗</span></a><?php endif; ?>
<?php if($access->can($me,'authorization','users')): ?><a class="aa-quick-link" href="<?php echo e(route('authority.admin.authorization.users.index')); ?>"><span><?php echo e(t('Authority Users','অথরিটি ইউজার')); ?></span><span>↗</span></a><?php endif; ?>
<?php if($access->can($me,'platform-settings','navigation','modules')): ?><a class="aa-quick-link" href="<?php echo e(route('authority.admin.navigation.modules.index')); ?>"><span><?php echo e(t('Authority Navigation','অথরিটি নেভিগেশন')); ?></span><span>↗</span></a><?php endif; ?>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('authority.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/authority/admin/dashboard/overview/index.blade.php ENDPATH**/ ?>
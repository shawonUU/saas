<?php $__env->startSection('content'); ?>
<div class="card auth">
    <h1 class="title"><?php echo e(t('Reset password', 'পাসওয়ার্ড পরিবর্তন')); ?></h1>
    <?php if($errors->any()): ?><p class="hint"><?php echo e($errors->first()); ?></p><?php endif; ?>
    <form method="post" action="<?php echo e($action); ?>"><?php echo csrf_field(); ?>
        <input type="hidden" name="token" value="<?php echo e($token); ?>">
        <label for="email"><?php echo e(t('Email', 'ইমেইল')); ?></label>
        <input id="email" name="email" type="email" value="<?php echo e(old('email', $email)); ?>" autocomplete="email" required>
        <label for="password"><?php echo e(t('New password', 'নতুন পাসওয়ার্ড')); ?></label>
        <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required>
        <label for="password_confirmation"><?php echo e(t('Confirm password', 'পাসওয়ার্ড নিশ্চিত করুন')); ?></label>
        <input id="password_confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
        <button class="btn wide" type="submit"><?php echo e(t('Update password', 'পাসওয়ার্ড পরিবর্তন করুন')); ?></button>
    </form>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make($layout, array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\portals\password-reset.blade.php ENDPATH**/ ?>
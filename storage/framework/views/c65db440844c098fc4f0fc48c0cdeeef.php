<div class="op-brand">
    <?php if($printMeta['logoUrl']): ?><img class="op-brand-logo" src="<?php echo e($printMeta['logoUrl']); ?>" alt="<?php echo e($business->name); ?>"><?php endif; ?>
    <h2 class="op-business-name"><?php echo e($business->name); ?></h2>
    <?php if($printMeta['branchName']): ?><p><strong><?php echo e($printMeta['branchName']); ?></strong></p><?php endif; ?>
    <?php if($printMeta['branchAddress'] ?: $business->address): ?><p class="op-pre"><?php echo e($printMeta['branchAddress'] ?: $business->address); ?></p><?php endif; ?>
    <?php if($printMeta['branchPhone'] ?: $business->phone): ?><p><?php echo e(t('Phone', 'ফোন')); ?>: <?php echo e($printMeta['branchPhone'] ?: $business->phone); ?></p><?php endif; ?>
    <?php if($business->email): ?><p><?php echo e($business->email); ?></p><?php endif; ?>
</div>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\print\brand.blade.php ENDPATH**/ ?>
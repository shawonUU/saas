<div class="op-status <?php echo e($printMeta['cancelled'] ? 'op-status-cancelled' : ($printMeta['provisional'] ? 'op-status-warning' : '')); ?>">
    <strong><?php echo e($printMeta['statusLabel']); ?></strong>
    <?php if($printMeta['statusMessage']): ?><span><?php echo e($printMeta['statusMessage']); ?></span><?php endif; ?>
</div>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\print\status.blade.php ENDPATH**/ ?>
<div class="op-item-name"><?php echo e($item->name); ?></div>
<?php if(is_array($item->modifier_snapshot) && $item->modifier_snapshot): ?>
    <div class="op-item-detail">
        <?php $__currentLoopData = $item->modifier_snapshot; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $modifier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php if(is_array($modifier) && filled($modifier['name'] ?? null)): ?>
                <p><?php echo e(t((string) $modifier['name'], $modifier['name_bn'] ?? null)); ?></p>
            <?php endif; ?>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>
<?php endif; ?>
<?php if($item->kitchen_note): ?><div class="op-item-detail op-pre"><?php echo e($item->kitchen_note); ?></div><?php endif; ?>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\print\item-description.blade.php ENDPATH**/ ?>
<?php $grant=$grants->get($type.':'.$node->id); ?>
<div class="aa-tree-row"><strong><?php echo e($label); ?></strong><div class="aa-rights">
<?php $__currentLoopData = ['view'=>t('View','দেখা'),'create'=>t('Create','তৈরি'),'update'=>t('Update','আপডেট'),'delete'=>t('Delete','মুছা')]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $action=>$labelAction): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<?php $value=$grant?->{'can_'.$action}; ?>
<label><?php echo e($labelAction); ?><select name="grants[<?php echo e($type); ?>][<?php echo e($node->id); ?>][<?php echo e($action); ?>]" aria-label="<?php echo e($label); ?> - <?php echo e($labelAction); ?>">
<option value="inherit" <?php if($value===null): echo 'selected'; endif; ?>>—</option><option value="allow" <?php if($value!==null && (int)$value===1): echo 'selected'; endif; ?>>✓</option><option value="deny" <?php if($value!==null && (int)$value===0): echo 'selected'; endif; ?>>×</option>
</select></label>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div></div><?php /**PATH C:\laragon\www\saas-backend\resources\views/authority/admin/authorization/access-control/partials/override.blade.php ENDPATH**/ ?>
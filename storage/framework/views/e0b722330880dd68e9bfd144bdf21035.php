<?php $grant=$grants->get($type.':'.$node->id); ?>
<div class="aa-tree-row"><strong><?php echo e($label); ?></strong><div class="aa-rights">
<?php $__currentLoopData = ['view'=>t('View','দেখা'),'create'=>t('Create','তৈরি'),'update'=>t('Update','আপডেট'),'delete'=>t('Delete','মুছা')]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $action=>$name): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<label><?php echo e($name); ?><input type="checkbox" name="grants[<?php echo e($type); ?>][<?php echo e($node->id); ?>][<?php echo e($action); ?>]" value="1" <?php if((bool)($grant?->{'can_'.$action}??false)): echo 'checked'; endif; ?> <?php if($role->is_system): echo 'disabled'; endif; ?>></label>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div></div><?php /**PATH C:\laragon\www\saas-backend\resources\views/authority/admin/authorization/roles/partials/grant.blade.php ENDPATH**/ ?>
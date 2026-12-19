<?php
$key=$scopeType.':'.$entry->id;
$grant=$grants->get($key);
$roleGrant=$roleEntries->get($key);
?>
<div class="aau-scope-row"><div class="aau-scope-name"><strong><?php echo e($entryLabel); ?></strong><small><?php echo e(ucfirst($scopeType)); ?> · <?php echo e($entry->slug); ?></small></div><div class="aau-rights">
<?php $__currentLoopData = $actions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $action=>$actionLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<?php
$value=$grant?->{'can_'.$action};
$state=$value===null ? 'inherit' : ((int)$value===1 ? 'allow' : 'deny');
$roleAllowed=(bool)($roleGrant?->{'can_'.$action} ?? false);
?>
<label class="aau-right"><span><?php echo e($actionLabel); ?> <small><?php echo e(t('Role:','রোল:')); ?> <?php echo e($roleAllowed?t('Yes','হ্যাঁ'):t('No','না')); ?></small></span><select class="aau-field" name="grants[<?php echo e($scopeType); ?>][<?php echo e($entry->id); ?>][<?php echo e($action); ?>]" aria-label="<?php echo e($entryLabel); ?> - <?php echo e($actionLabel); ?>" <?php if(!$canEdit): echo 'disabled'; endif; ?>><option value="inherit" <?php if($state==='inherit'): echo 'selected'; endif; ?>><?php echo e(t('Inherit','রোল')); ?></option><option value="allow" <?php if($state==='allow'): echo 'selected'; endif; ?>><?php echo e(t('Allow','অনুমতি')); ?></option><option value="deny" <?php if($state==='deny'): echo 'selected'; endif; ?>><?php echo e(t('Deny','নিষেধ')); ?></option></select></label>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div></div>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\authority\admin\authorization\access-control\partials\scope-row.blade.php ENDPATH**/ ?>
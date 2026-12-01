<?php $__env->startSection('content'); ?>
<div class="aa-page-head"><div><div class="aa-overline"><?php echo e(t('Role permissions','রোল পারমিশন')); ?></div><h1><?php echo e($role->name); ?></h1><p><?php echo e(t('Grant actions separately for each Module, Menu and Child Menu. A denied parent blocks its children.','প্রতিটি মডিউল, মেনু ও চাইল্ডে আলাদা অনুমতি। প্যারেন্ট বন্ধ হলে চাইল্ডও বন্ধ।')); ?></p></div><a href="<?php echo e(route('authority.admin.authorization.roles.index')); ?>" class="aa-button secondary"><?php echo e(t('Back','ফিরুন')); ?></a></div>
<form method="post" action="<?php echo e(route('authority.admin.authorization.roles.access.save',$role->id)); ?>"><?php echo csrf_field(); ?> <?php echo method_field('PUT'); ?>
<div class="aa-card">
<?php $__currentLoopData = $tree; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $module): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<div class="aa-tree-module">
<?php echo $__env->make('authority.admin.authorization.roles.partials.grant',['type'=>'module','node'=>$module,'label'=>t($module->name,$module->name_bn)], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__currentLoopData = $module->menus; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $menu): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><div class="aa-tree-menu">
<?php echo $__env->make('authority.admin.authorization.roles.partials.grant',['type'=>'menu','node'=>$menu,'label'=>t($menu->name,$menu->name_bn)], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__currentLoopData = $menu->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $child): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><div class="aa-tree-child">
<?php echo $__env->make('authority.admin.authorization.roles.partials.grant',['type'=>'child','node'=>$child,'label'=>t($child->name,$child->name_bn)], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<h2><?php echo e(t('Extra permissions','অতিরিক্ত পারমিশন')); ?></h2><div class="aa-grid"><?php $__currentLoopData = $extras; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $permission): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><label class="aa-label"><span><input type="checkbox" name="extras[]" value="<?php echo e($permission->id); ?>" <?php if(in_array($permission->id,$extraIds)): echo 'checked'; endif; ?>> <?php echo e(t($permission->name,$permission->name_bn)); ?></span><small><?php echo e($permission->key); ?></small></label><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></div>
<div class="aa-toolbar" style="margin-top:20px"><button type="submit" class="aa-button" <?php if($role->is_system): echo 'disabled'; endif; ?>><?php echo e(t('Save role permissions','রোল পারমিশন সংরক্ষণ')); ?></button></div>
<?php if($role->is_system): ?><p class="aa-muted"><?php echo e(t('System Admin permissions are maintained by the seeder.','সিস্টেম Admin পারমিশন Seeder দ্বারা নির্ধারিত।')); ?></p><?php endif; ?>
</div></form>
<?php $__env->stopSection(); ?>
<?php echo $__env->make('authority.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/authority/admin/authorization/roles/access.blade.php ENDPATH**/ ?>
<?php $__env->startSection('content'); ?>
<div class="ret-page listui-page">
<?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><h1><?php echo e(t('Branch Prices & Availability','শাখার মূল্য ও পণ্যের প্রাপ্যতা')); ?></h1><p><?php echo e($branch->name); ?> · <?php echo e(t('Sales Order, Retail POS and Restaurant POS only','শুধু সেলস অর্ডার, রিটেইল পস ও রেস্টুরেন্ট পস')); ?></p></div></div>
<?php if(session('success')): ?><div class="ret-toast"><?php echo e(session('success')); ?></div><?php endif; ?>
<?php if($errors->any()): ?><div class="ret-error"><?php echo e($errors->first()); ?></div><?php endif; ?>
<p><?php echo e(t('Leave the override price blank to use the business price. Pending changes do not affect sales. Finish affected open or pending orders before changing a variant.','বিজনেসের মূল্য ব্যবহার করতে শাখার মূল্য খালি রাখুন। অপেক্ষমাণ পরিবর্তন বিক্রয়ে কার্যকর হবে না। পরিবর্তনের আগে সংশ্লিষ্ট চলমান বা অপেক্ষমাণ অর্ডার শেষ করুন।')); ?></p>
<form method="GET" action="<?php echo e(route('business.admin.configurations.products.branch-settings.index')); ?>" class="ret-toolbar"><input name="search" value="<?php echo e($search); ?>" placeholder="<?php echo e(t('Search product or SKU','পণ্য বা এসকেইউ খুঁজুন')); ?>"><button class="ret-btn"><?php echo e(t('Search','খুঁজুন')); ?></button></form>
<div style="overflow:auto"><table class="ret-table" style="width:100%;min-width:780px"><thead><tr><th><?php echo e(t('Product / Variant','পণ্য / ভ্যারিয়েন্ট')); ?></th><th><?php echo e(t('Business Price','বিজনেস মূল্য')); ?></th><th><?php echo e(t('Current Price','বর্তমান মূল্য')); ?></th><th><?php echo e(t('Branch Settings','শাখা সেটিংস')); ?></th></tr></thead><tbody>
<?php $__empty_1 = true; $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $record): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
<?php $override=$overrides->get($record->id); $waiting=$pending->has($record->id); ?>
<tr><td><?php echo e(t($record->product->name,$record->product->name_bn)); ?><br><small><?php echo e($record->sku); ?> · <?php echo e($record->size?->name); ?> <?php echo e($record->color?->name); ?></small></td><td><?php echo e(number_format((float)$record->price,2)); ?></td><td><?php echo e(number_format((float)($override?->selling_price??$record->price),2)); ?><br><small><?php echo e($override&&!$override->is_available?t('Not for sale','বিক্রয় বন্ধ'):t('Available','বিক্রয়যোগ্য')); ?></small></td><td>
<?php if($waiting): ?><strong><?php echo e(t('Pending approval','অনুমোদনের অপেক্ষায়')); ?></strong>
<?php elseif($permissions['update']): ?>
<form method="POST" action="<?php echo e(route('business.admin.configurations.products.branch-settings.update',['record'=>$record->id])); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
<?php echo csrf_field(); ?> <?php echo method_field('PUT'); ?>
<input type="hidden" name="branch_id" value="<?php echo e($branch->id); ?>"><input type="hidden" name="branch_context_id" value="<?php echo e($branch->id); ?>"><input type="hidden" name="version" value="<?php echo e($versions[$record->id]); ?>">
<input aria-label="<?php echo e(t('Override price','শাখার মূল্য')); ?>" name="price" type="number" min="0" max="9999999999.99" step="0.01" style="width:135px" value="<?php echo e($override?->selling_price); ?>" placeholder="<?php echo e(t('Inherit price','ডিফল্ট মূল্য')); ?>">
<select name="available" aria-label="<?php echo e(t('Availability','প্রাপ্যতা')); ?>"><option value="1" <?php if(!$override||$override->is_available): echo 'selected'; endif; ?>><?php echo e(t('Available','বিক্রয়যোগ্য')); ?></option><option value="0" <?php if($override&&!$override->is_available): echo 'selected'; endif; ?>><?php echo e(t('Unavailable','বিক্রয় বন্ধ')); ?></option></select>
<button class="ret-btn"><?php echo e(t('Save','সংরক্ষণ')); ?></button><?php if($override): ?><button class="ret-btn alt" name="reset" value="1"><?php echo e(t('Reset','ডিফল্ট')); ?></button><?php endif; ?>
</form>
<?php else: ?><small><?php echo e($override?t('Branch override','শাখার নিজস্ব সেটিংস'):t('Business default','বিজনেস ডিফল্ট')); ?></small><?php endif; ?>
</td></tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="4"><?php echo e(t('No active saleable variants found.','বিক্রয়যোগ্য ভ্যারিয়েন্ট পাওয়া যায়নি।')); ?></td></tr><?php endif; ?>
</tbody></table></div>
<?php echo e($records->links()); ?>

</main></div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/configurations/products/branch-settings/index.blade.php ENDPATH**/ ?>
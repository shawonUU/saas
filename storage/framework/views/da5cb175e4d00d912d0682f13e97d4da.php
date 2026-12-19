<?php
$plan = $plan ?? null;
$formKey = $formKey ?? ($plan ? 'plan-'.$plan->id : 'plan-create');
$selected = $plan ? [
    'module'=>$plan->modules->where('is_enabled',true)->pluck('module_id')->map(fn($id)=>(int)$id)->all(),
    'menu'=>$plan->menus->where('is_enabled',true)->pluck('menu_id')->map(fn($id)=>(int)$id)->all(),
    'child'=>$plan->childMenus->where('is_enabled',true)->pluck('child_menu_id')->map(fn($id)=>(int)$id)->all(),
] : ['module'=>[],'menu'=>[],'child'=>[]];
?>
<div class="aa-grid cols-3">
<label class="aa-label"><?php echo e(t('Business Category','বিজনেস ক্যাটাগরি')); ?><select class="aa-field" name="business_category_id" data-plan-category required <?php if((bool)$plan): echo 'disabled'; endif; ?>><option value=""><?php echo e(t('Select category','ক্যাটাগরি নির্বাচন')); ?></option><?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cat): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($cat->id); ?>" <?php if((int)($plan?->business_category_id??0)===(int)$cat->id): echo 'selected'; endif; ?>><?php echo e(t($cat->name,$cat->name_bn)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select><?php if($plan): ?><input type="hidden" name="business_category_id" value="<?php echo e($plan->business_category_id); ?>"><?php endif; ?></label>
<label class="aa-label"><?php echo e(t('Plan name','প্ল্যান নাম')); ?><input class="aa-field" name="name" value="<?php echo e($plan?->name); ?>" maxlength="150" required></label>
<label class="aa-label">Slug<input class="aa-field" name="slug" value="<?php echo e($plan?->slug); ?>" maxlength="150" required></label>
<label class="aa-label"><?php echo e(t('Price','মূল্য')); ?><input class="aa-field" type="number" step=".01" min="0" name="price" value="<?php echo e($plan?->price??0); ?>" required></label>
<label class="aa-label"><?php echo e(t('Currency','মুদ্রা')); ?><input class="aa-field" name="currency" maxlength="3" value="<?php echo e($plan?->currency??'BDT'); ?>" required></label>
<label class="aa-label"><?php echo e(t('Billing cycle','বিলিং চক্র')); ?><select class="aa-field" name="billing_cycle"><option value="Monthly" <?php if(($plan?->billing_cycle??'Monthly')==='Monthly'): echo 'selected'; endif; ?>><?php echo e(t('Monthly','মাসিক')); ?></option><option value="Yearly" <?php if(($plan?->billing_cycle??'Monthly')==='Yearly'): echo 'selected'; endif; ?>><?php echo e(t('Yearly','বার্ষিক')); ?></option></select></label>
<label class="aa-label"><?php echo e(t('Billing interval','বিলিং ইন্টারভ্যাল')); ?><input class="aa-field" type="number" name="billing_interval" min="1" max="120" value="<?php echo e($plan?->billing_interval??1); ?>" required></label>
<label class="aa-label"><?php echo e(t('Trial days','ট্রায়াল দিন')); ?><input class="aa-field" type="number" name="trial_days" min="0" max="365" value="<?php echo e($plan?->trial_days??0); ?>" required></label>
<label class="aa-label"><?php echo e(t('Status','স্ট্যাটাস')); ?><select class="aa-field" name="is_active"><option value="1" <?php if($plan?->is_active??true): echo 'selected'; endif; ?>><?php echo e(t('Active','সক্রিয়')); ?></option><option value="0" <?php if($plan && !$plan->is_active): echo 'selected'; endif; ?>><?php echo e(t('Inactive','নিষ্ক্রিয়')); ?></option></select></label>
<label class="aa-label aa-full"><?php echo e(t('Description','বিবরণ')); ?><textarea class="aa-field" name="description" rows="2" maxlength="2000"><?php echo e($plan?->description); ?></textarea></label>
</div>
<section class="aa-plan-features"><div class="aa-form-section"><?php echo e(t('Module → Menu → Child Menu entitlements','মডিউল → মেনু → চাইল্ড মেনু অনুমতি')); ?></div><p><?php echo e(t('Only features mapped to the selected business category can be selected.','নির্বাচিত ক্যাটাগরির অনুমোদিত ফিচারগুলোই নির্বাচন করা যাবে।')); ?></p>
<?php $__currentLoopData = $tree; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $module): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<div class="aa-tree-module" data-plan-row data-type="module" data-id="<?php echo e($module->id); ?>"><label><input type="checkbox" name="features[module][<?php echo e($module->id); ?>]" value="1" <?php if(in_array($module->id,$selected['module'])): echo 'checked'; endif; ?>> <strong><?php echo e(t($module->name,$module->name_bn)); ?></strong></label>
<?php $__currentLoopData = $module->menus; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $menu): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<div class="aa-tree-menu" data-plan-row data-type="menu" data-id="<?php echo e($menu->id); ?>"><label><input type="checkbox" name="features[menu][<?php echo e($menu->id); ?>]" value="1" <?php if(in_array($menu->id,$selected['menu'])): echo 'checked'; endif; ?>> <?php echo e(t($menu->name,$menu->name_bn)); ?></label>
<?php $__currentLoopData = $menu->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $child): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<div class="aa-tree-child" data-plan-row data-type="child" data-id="<?php echo e($child->id); ?>"><label><input type="checkbox" name="features[child][<?php echo e($child->id); ?>]" value="1" <?php if(in_array($child->id,$selected['child'])): echo 'checked'; endif; ?>> <?php echo e(t($child->name,$child->name_bn)); ?></label></div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</section>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\authority\admin\businesses\subscriptions\plans\partials\form-fields.blade.php ENDPATH**/ ?>
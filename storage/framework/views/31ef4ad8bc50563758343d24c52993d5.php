<?php if(isset($catalogPending) && $catalogPending->isNotEmpty()): ?>
<section class="ret-card" style="margin-bottom:16px">
 <h2><?php echo e(t('Pending catalog changes','অপেক্ষমাণ পণ্য ও রেসিপি পরিবর্তন')); ?></h2>
 <p class="ret-help"><?php echo e(t('These requests have not changed live stock, pricing or recipes. Review them in Pending Approvals. Showing up to 100 requests.','এই আবেদনগুলো কার্যকর স্টক, মূল্য বা রেসিপি পরিবর্তন করেনি। Pending Approvals-এ পর্যালোচনা করুন। সর্বোচ্চ ১০০টি আবেদন দেখানো হচ্ছে।')); ?></p>
 <div class="cfg-table-scroll"><table class="cfg-table ret-table"><thead><tr><th><?php echo e(t('Request','আবেদন')); ?></th><th><?php echo e(t('Action','কার্যক্রম')); ?></th><th><?php echo e(t('Record ID','রেকর্ড আইডি')); ?></th><th><?php echo e(t('Requested details','আবেদিত বিবরণ')); ?></th><th><?php echo e(t('Approval','অনুমোদন')); ?></th></tr></thead><tbody>
 <?php $__currentLoopData = $catalogPending; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $change): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
 <?php $proposal=json_decode($change->after_data,true); ?>
 <tr><td>CAT-<?php echo e($change->id); ?></td><td><?php echo e($change->operation); ?></td><td><?php echo e($change->record_id ?? '—'); ?></td><td><?php if(isset($proposal['data'])): ?><?php echo e($proposal['data']['name'] ?? ''); ?> · <?php echo e($proposal['data']['sku'] ?? ''); ?><?php elseif(isset($proposal['food_variant_id'])): ?><?php echo e(t('Food variant','খাবারের ভ্যারিয়েন্ট')); ?> #<?php echo e($proposal['food_variant_id']); ?> / <?php echo e(t('Ingredient variant','উপকরণ ভ্যারিয়েন্ট')); ?> #<?php echo e($proposal['ingredient_variant_id']); ?> · <?php echo e($proposal['quantity']); ?><?php elseif(array_key_exists('is_ingredient',$proposal??[])): ?><?php echo e($proposal['is_ingredient']?t('Assign','বরাদ্দ'):t('Unassign','বরাদ্দ বাতিল')); ?><?php else: ?><?php echo e(t('Deactivate or remove','নিষ্ক্রিয় বা সরান')); ?><?php endif; ?></td><td><?php echo e(t('Pending','অপেক্ষমাণ')); ?></td></tr>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
 </tbody></table></div>
</section>
<?php endif; ?>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/configurations/approval/catalog-pending.blade.php ENDPATH**/ ?>
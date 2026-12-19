<tr class="aa-list-filter-row" id="aa-list-filter-row">
<?php $__currentLoopData = $aaListColumns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $aaColumn): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <th>
        <div class="aa-list-filter-cell">
        <?php if(($aaColumn['key']??null)!==null && (($aaColumn['key']??null)!=='approval_status' || request()->attributes->get('authority_list_approval_filter',false))): ?>
            <?php $fieldKey=$aaColumn['key']; $selected=(string)data_get(request()->query('f',[]),$fieldKey,''); ?>
            <?php if(($aaColumn['type']??'text')==='bool'): ?>
                <select form="aa-filter-form" class="aa-list-filter-input" name="f[<?php echo e($fieldKey); ?>]" aria-label="<?php echo e(t('Filter','ফিল্টার')); ?> <?php echo e($fieldKey); ?>">
                    <option value=""><?php echo e(t('All','সব')); ?></option><option value="1" <?php if($selected==='1'): echo 'selected'; endif; ?>><?php echo e(t('Active','সক্রিয়')); ?></option><option value="0" <?php if($selected==='0'): echo 'selected'; endif; ?>><?php echo e(t('Inactive','নিষ্ক্রিয়')); ?></option>
                </select>
            <?php elseif(($aaColumn['type']??'text')==='approval'): ?>
                <select form="aa-filter-form" class="aa-list-filter-input" name="f[<?php echo e($fieldKey); ?>]" aria-label="<?php echo e(t('Filter','ফিল্টার')); ?> <?php echo e($fieldKey); ?>">
                    <option value=""><?php echo e(t('All','সব')); ?></option>
                    <?php $__currentLoopData = ['Approved','Pending','Rejected','Cancelled']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($status); ?>" <?php if($selected===$status): echo 'selected'; endif; ?>><?php echo e($status); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            <?php else: ?>
                <input class="aa-list-filter-input" type="<?php echo e(($aaColumn['type']??'')==='date'?'date':'search'); ?>" name="f[<?php echo e($fieldKey); ?>]" form="aa-filter-form" value="<?php echo e($selected); ?>" placeholder="<?php echo e(t('Filter...','ফিল্টার...')); ?>" aria-label="<?php echo e(t('Filter','ফিল্টার')); ?> <?php echo e($fieldKey); ?>" autocomplete="off">
            <?php endif; ?>
        <?php endif; ?>
        <?php if($loop->last): ?>
            <button type="submit" form="aa-filter-form" class="aa-button aa-list-go" title="<?php echo e(t('Apply filters','ফিল্টার প্রয়োগ')); ?>"><?php echo e(t('Go','যাও')); ?></button>
        <?php endif; ?>
        </div>
    </th>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</tr>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\authority\admin\partials\list-filter-row.blade.php ENDPATH**/ ?>
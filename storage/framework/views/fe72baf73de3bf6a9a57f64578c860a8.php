<form method="GET" action="<?php echo e(url()->current()); ?>" class="aa-list-toolbar" id="aa-filter-form">
    <div class="aa-list-toolbar-actions">
        <select name="per_page" class="aa-field aa-list-per-page" aria-label="<?php echo e(t('Rows per page','প্রতি পৃষ্ঠায় সারি')); ?>" onchange="this.form.requestSubmit()" data-search-select="off">
            <?php $__currentLoopData = [10,15,25,50,100]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $limit): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($limit); ?>" <?php if((int)request('per_page', $aaDefaultPerPage ?? 15)===$limit): echo 'selected'; endif; ?>><?php echo e($limit); ?> <?php echo e(t('per page','প্রতি পৃষ্ঠায়')); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
        <button type="button" class="aa-list-toggle aa-button secondary" data-aa-list-toggle aria-controls="aa-list-filter-row" aria-expanded="true">☷ <span><?php echo e(t('Hide Column Filters','কলাম ফিল্টার লুকান')); ?></span></button>
        <a class="aa-button secondary aa-list-reset" href="<?php echo e(url()->current()); ?>" title="<?php echo e(t('Reset all filters','সব ফিল্টার রিসেট')); ?>">↺ <span><?php echo e(t('Reset','রিসেট')); ?></span></a>
        <span class="aa-list-separator" aria-hidden="true"></span>
        <button class="aa-button secondary aa-list-excel" type="submit" name="export" value="excel" title="<?php echo e(t('Download filtered Excel','ফিল্টার করা এক্সেল')); ?>">▧ <span>Excel</span></button>
        <button class="aa-button secondary aa-list-pdf" type="submit" name="export" value="pdf" title="<?php echo e(t('Download filtered PDF','ফিল্টার করা পিডিএফ')); ?>">▤ <span>PDF</span></button>
    </div>
</form>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/authority/admin/partials/list-toolbar.blade.php ENDPATH**/ ?>
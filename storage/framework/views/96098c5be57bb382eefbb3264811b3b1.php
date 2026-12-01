<div class="aa-pagination aa-list-footer">
    <span class="aa-list-count"><?php echo e(($paginator->firstItem()??0)); ?>–<?php echo e(($paginator->lastItem()??0)); ?> <?php echo e(t('of','মোট')); ?> <?php echo e($paginator->total()); ?> <?php echo e(t('records','রেকর্ড')); ?></span>
    <nav class="aa-list-pages" aria-label="<?php echo e(t('List pages','তালিকার পৃষ্ঠা')); ?>">
        <?php if($paginator->onFirstPage()): ?><span class="aa-list-page-disabled"><?php echo e(t('Prev','আগের')); ?></span><?php else: ?><a href="<?php echo e($paginator->previousPageUrl()); ?>"><?php echo e(t('Prev','আগের')); ?></a><?php endif; ?>
        <span><?php echo e($paginator->currentPage()); ?> / <?php echo e($paginator->lastPage()); ?></span>
        <?php if($paginator->hasMorePages()): ?><a href="<?php echo e($paginator->nextPageUrl()); ?>"><?php echo e(t('Next','পরের')); ?></a><?php else: ?><span class="aa-list-page-disabled"><?php echo e(t('Next','পরের')); ?></span><?php endif; ?>
    </nav>
</div>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/authority/admin/partials/list-pagination.blade.php ENDPATH**/ ?>
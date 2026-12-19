<?php
    $termInterval = max(1, (int) ($interval ?? 1));
    $termYearly = strtolower((string) ($cycle ?? 'Monthly')) === 'yearly';
?>
<?php if($unlimited ?? false): ?><?php echo e(t('No expiry date','মেয়াদ নির্ধারিত নেই')); ?><?php else: ?><?php echo e($termInterval); ?> <?php echo e($termYearly ? ($termInterval === 1 ? t('year','বছর') : t('years','বছর')) : ($termInterval === 1 ? t('month','মাস') : t('months','মাস'))); ?><?php endif; ?>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\portals\partials\subscription-term.blade.php ENDPATH**/ ?>
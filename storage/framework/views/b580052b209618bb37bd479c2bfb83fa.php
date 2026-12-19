<!doctype html>
<html lang="<?php echo e(session('portal_lang', 'en')); ?>" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="order-print-document" content="<?php echo e($document); ?>">
    <title><?php echo e($documentTitle); ?> · <?php echo e($order->order_no); ?></title>
    <?php echo $__env->make('portals.partials.ui-theme-bootstrap', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('public.business.admin.sales.orders.print.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</head>
<body class="op-page <?php echo e($document === 'bill' ? 'op-page-bill' : 'op-page-a4'); ?>" data-order-document="<?php echo e($document); ?>" data-paper-width="<?php echo e($document === 'bill' ? $paperWidth : 'a4'); ?>" style="--op-paper-width:<?php echo e($paperWidth); ?>mm;--op-bill-content:<?php echo e($paperWidth - 6); ?>mm">
    <header class="op-toolbar print-toolbar" aria-label="<?php echo e(t('Print controls', 'প্রিন্ট নিয়ন্ত্রণ')); ?>">
        <div class="op-toolbar-top">
            <a class="op-button op-back" href="<?php echo e($backUrl); ?>">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m14 6-6 6 6 6M8 12h12"/></svg>
                <?php echo e(t('Back to order', 'অর্ডারে ফিরুন')); ?>

            </a>
            <span class="op-preview-reference"><?php echo e($order->order_no); ?></span>
            <button class="op-button op-print-button" type="button" onclick="window.print()">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 8V3h10v5M7 17H4a1 1 0 0 1-1-1v-6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v6a1 1 0 0 1-1 1h-3M7 14h10v7H7z"/><path d="M17 11h1"/></svg>
                <?php echo e(t('Print', 'প্রিন্ট করুন')); ?>

            </button>
        </div>
        <div class="op-toolbar-bottom">
            <nav class="op-document-tabs" aria-label="<?php echo e(t('Print document', 'প্রিন্টের ডকুমেন্ট')); ?>">
                <a href="<?php echo e($printUrls['invoice']); ?>" <?php if($document === 'invoice'): ?> aria-current="page" <?php endif; ?>><?php echo e(t('Invoice', 'ইনভয়েস')); ?> <span>A4</span></a>
                <a href="<?php echo e($printUrls['challan']); ?>" <?php if($document === 'challan'): ?> aria-current="page" <?php endif; ?>><?php echo e(t('Challan', 'চালান')); ?> <span>A4</span></a>
                <a href="<?php echo e($printUrls['bill']); ?>" <?php if($document === 'bill'): ?> aria-current="page" <?php endif; ?>><?php echo e(t('Bill', 'বিল')); ?> <span><?php echo e(t('POS', 'পস')); ?></span></a>
            </nav>
            <?php if($document === 'bill'): ?>
                <div class="op-paper-options" role="group" aria-label="<?php echo e(t('Bill paper width', 'বিলের কাগজের প্রস্থ')); ?>">
                    <span><?php echo e(t('Paper', 'কাগজ')); ?></span>
                    <a href="<?php echo e($printUrls['bill']); ?>?paper=80" <?php if($paperWidth === 80): ?> aria-current="true" <?php endif; ?>>80 <?php echo e(t('mm', 'মিমি')); ?></a>
                    <a href="<?php echo e($printUrls['bill']); ?>?paper=58" <?php if($paperWidth === 58): ?> aria-current="true" <?php endif; ?>>58 <?php echo e(t('mm', 'মিমি')); ?></a>
                </div>
            <?php endif; ?>
        </div>
        <p class="op-print-hint"><?php if($document === 'bill'): ?><?php echo e(t('Choose the matching roll width in your printer settings. Turn off browser headers and footers.', 'প্রিন্টারের সেটিংসে একই প্রস্থের রোল নির্বাচন করুন। ব্রাউজারের হেডার ও ফুটার বন্ধ রাখুন।')); ?><?php else: ?><?php echo e(t('A4 portrait · Print at 100% scale. Turn off browser headers and footers for a clean copy.', 'A4 পোর্ট্রেট · ১০০% স্কেলে প্রিন্ট করুন। পরিষ্কার কপির জন্য ব্রাউজারের হেডার ও ফুটার বন্ধ রাখুন।')); ?><?php endif; ?></p>
    </header>

    <main class="op-preview" aria-label="<?php echo e(t('Print preview', 'প্রিন্ট প্রিভিউ')); ?>">
        <article class="op-document <?php echo e($document === 'bill' ? 'op-bill' : 'op-a4'); ?>" data-order-document="<?php echo e($document); ?>">
            <?php echo $__env->yieldContent('document'); ?>
        </article>
    </main>
</body>
</html>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\print\layout.blade.php ENDPATH**/ ?>
<?php $__env->startSection('content'); ?>
<?php
    $typeLabels = [
        'opening_balance' => t('Opening balance', 'প্রারম্ভিক মজুত'),
        'owner_contribution' => t('Owner contribution', 'মালিকের দেওয়া পণ্য'),
        'free_receipt' => t('Free samples / bonus', 'বিনামূল্যের নমুনা / বোনাস'),
    ];
    $postingLabels = [
        'not_posted' => t('Not posted', 'পোস্ট হয়নি'),
        'posting' => t('Posting', 'পোস্ট হচ্ছে'),
        'posted' => t('Posted', 'পোস্ট হয়েছে'),
    ];
?>
<div class="ret-page listui-page">
    <?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('public.business.admin.shared.list-ui.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
    <main class="workspace-content">
        <div class="ret-title">
            <div>
                <button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle aria-label="<?php echo e(t('Open navigation','মেনু খুলুন')); ?>">☰</button>
                <h1><?php echo e(t('Stock In', 'স্টক ইন')); ?></h1>
                <p><?php echo e(t('Add stock directly with quantity, unit rate and the correct accounting source.', 'পরিমাণ, একক দর ও সঠিক হিসাবের উৎস দিয়ে সরাসরি মজুত যোগ করুন।')); ?></p>
            </div>
            <div class="ret-actions">
                <?php if($canViewPoReceive): ?>
                    <a class="ret-btn alt" href="<?php echo e(route('business.admin.inventory.po-receive.index', ['business' => $businessKey])); ?>"><?php echo e(t('PO Receive', 'ক্রয় আদেশ গ্রহণ')); ?></a>
                <?php endif; ?>
                <?php if($permissions['create']): ?>
                    <button type="button" class="ret-btn" data-listui-open="stock-in-create"><?php echo e(t('New direct receipt', 'সরাসরি স্টক গ্রহণ')); ?></button>
                <?php endif; ?>
            </div>
        </div>

        <?php if(session('success')): ?><div class="ret-toast" role="status"><?php echo e(session('success')); ?></div><?php endif; ?>
        <?php if($permissions['create']): ?>
            <?php echo $__env->make('public.business.admin.inventory.stock-in.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        <?php endif; ?>

        <section class="ret-card">
            <div class="ret-title">
                <h2><?php echo e(t('Direct receipts', 'সরাসরি গ্রহণের রসিদ')); ?></h2>
                <?php if($canViewReceipts): ?>
                    <a href="<?php echo e(route('business.admin.purchase.receiving.index', ['business' => $businessKey])); ?>"><?php echo e(t('View purchase receipts', 'ক্রয়ের রসিদ দেখুন')); ?></a>
                <?php endif; ?>
            </div>
            <?php echo $__env->make('public.business.admin.shared.list-ui.standalone-toolbar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <div class="ret-table-wrap">
                <table class="ret-table">
                    <thead>
                        <tr>
                            <th><?php echo e(t('Receipt / reference', 'রসিদ / রেফারেন্স')); ?></th><th><?php echo e(t('Type', 'ধরন')); ?></th>
                            <th><?php echo e(t('Warehouse', 'গুদাম')); ?></th><th><?php echo e(t('Items', 'পণ্য')); ?></th>
                            <th><?php echo e(t('Value', 'মূল্য')); ?></th><th><?php echo e(t('Approval', 'অনুমোদন')); ?></th>
                            <th><?php echo e(t('Posting', 'পোস্টিং')); ?></th><th><?php echo e(t('Created', 'তৈরির তারিখ')); ?></th>
                        </tr>
                        <tr id="listui-colfilters" data-listui-filter-row>
                            <th><input class="cfg-input" form="listui-standard-form" name="f[reference]" aria-label="<?php echo e(t('Reference','রেফারেন্স')); ?>" value="<?php echo e(is_scalar(request('f.reference')) ? request('f.reference') : ''); ?>"></th>
                            <th><select class="cfg-input" form="listui-standard-form" name="f[type]" aria-label="<?php echo e(t('Receipt type','গ্রহণের ধরন')); ?>">
                                <option value=""><?php echo e(t('All','সব')); ?></option>
                                <?php $__currentLoopData = $typeLabels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($value); ?>" <?php if(request('f.type') === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select></th>
                            <th></th><th></th><th></th>
                            <th><?php echo $__env->make('public.business.admin.shared.list-ui.approval-filter', ['filterForm' => 'listui-standard-form'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></th>
                            <th><select class="cfg-input" form="listui-standard-form" name="f[posting_status]" aria-label="<?php echo e(t('Posting status','পোস্টিংয়ের অবস্থা')); ?>">
                                <option value=""><?php echo e(t('All','সব')); ?></option>
                                <?php $__currentLoopData = $postingLabels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($value); ?>" <?php if(request('f.posting_status') === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select></th>
                            <th><input class="cfg-input" type="date" form="listui-standard-form" name="f[created_at]" value="<?php echo e(is_scalar(request('f.created_at')) ? request('f.created_at') : ''); ?>" aria-label="<?php echo e(t('Creation date','তৈরির তারিখ')); ?>"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $receipt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr data-audit-table="stock_in_receipts" data-audit-id="<?php echo e($receipt->id); ?>">
                            <td><?php echo e($receipt->code); ?><br><?php echo e($receipt->reference); ?></td>
                            <td><?php echo e($typeLabels[$receipt->type] ?? $receipt->type); ?></td>
                            <td><?php echo e($receipt->warehouse ? t($receipt->warehouse->name, $receipt->warehouse->name_bn) : '—'); ?></td>
                            <td>
                                <details><summary><?php echo e($receipt->items->count()); ?> <?php echo e(t('items', 'টি পণ্য')); ?></summary>
                                    <?php $__currentLoopData = $receipt->items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $line): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <div><?php echo e($line->variant?->product ? t($line->variant->product->name, $line->variant->product->name_bn) : '—'); ?> · <?php echo e($line->variant?->sku ?? '#'.$line->variant_id); ?> · <?php echo e(number_format((float) $line->quantity, 3)); ?> × <?php echo e(number_format((float) $line->unit_cost, 2)); ?></div>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    <?php if($receipt->note): ?><p><?php echo e($receipt->note); ?></p><?php endif; ?>
                                </details>
                            </td>
                            <td><?php echo e(number_format((float) $receipt->total, 2)); ?></td>
                            <td><?php echo $__env->make('portals.partials.approval-status', ['approvalRecord' => $receipt], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></td>
                            <td><?php echo e($postingLabels[$receipt->posting_status] ?? $receipt->posting_status); ?></td>
                            <td><?php echo e($receipt->created_at?->format('d M Y')); ?></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr><td colspan="8"><?php echo e(t('No direct receipts found for this branch.', 'এই শাখায় সরাসরি গ্রহণের কোনো রসিদ পাওয়া যায়নি।')); ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php echo $__env->make('public.business.admin.shared.list-ui.pagination', ['paginator' => $records], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </section>
    </main>
</div>
<?php echo $__env->make('public.business.admin.shared.list-ui.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\inventory\stock-in\index.blade.php ENDPATH**/ ?>
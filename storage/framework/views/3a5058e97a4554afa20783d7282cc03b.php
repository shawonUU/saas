<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo e(t('Customers','কাস্টমার')); ?></title>
    <style>
        @page{margin:14mm 11mm}
        <?php if(is_file(public_path('fonts/NotoSansBengali-Regular.ttf'))): ?>
        @font-face{font-family:'CustomerReportBn';src:url("file:///<?php echo e(ltrim(str_replace('\\','/',public_path('fonts/NotoSansBengali-Regular.ttf')), '/')); ?>") format('truetype')}
        <?php endif; ?>
        body{font-family:'CustomerReportBn','DejaVu Sans',sans-serif;color:#19253b;font-size:9px}
        h1{font-size:18px;margin:0 0 4px}
        .meta{color:#62738b;font-size:9px;margin-bottom:15px}
        table{width:100%;border-collapse:collapse;table-layout:fixed}
        th{background:#5547d9;color:#fff;padding:8px 6px;text-align:left;font-size:8px}
        td{border-bottom:1px solid #e1e6ef;padding:7px 6px;vertical-align:top;word-wrap:break-word;overflow-wrap:break-word}
        tr:nth-child(even) td{background:#f6f8fc}
        .empty{text-align:center;padding:22px;color:#65738c}
    </style>
</head>
<body>
    <h1><?php echo e($business->name ?? t('Customers','কাস্টমার')); ?></h1>
    <div class="meta"><?php echo e(t('Customers Report','কাস্টমার রিপোর্ট')); ?> · <?php echo e(now()->format('d M Y, h:i A')); ?> · <?php echo e(t('Matching records','মোট রেকর্ড')); ?>: <?php echo e($records->count()); ?></div>
    <table>
        <thead><tr>
            <th style="width:5%"><?php echo e(t('ID','আইডি')); ?></th><th style="width:10%"><?php echo e(t('Code','কোড')); ?></th>
            <th style="width:14%"><?php echo e(t('Customer Name','কাস্টমারের নাম')); ?></th>
            <th style="width:14%"><?php echo e(t('Bangla Name','বাংলা নাম')); ?></th>
            <th style="width:11%"><?php echo e(t('Phone','ফোন')); ?></th>
            <th style="width:14%"><?php echo e(t('Email','ইমেইল')); ?></th>
            <th style="width:14%"><?php echo e(t('Address','ঠিকানা')); ?></th>
            <th style="width:8%"><?php echo e(t('Status','অবস্থা')); ?></th><th style="width:10%"><?php echo e(t('Approval Status','অনুমোদনের অবস্থা')); ?></th>
        </tr></thead>
        <tbody>
            <?php $__empty_1 = true; $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $record): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <tr>
                    <td><?php echo e($record->id); ?></td><td><?php echo e($record->code); ?></td>
                    <td><?php echo e($record->name); ?></td><td><?php echo e($record->name_bn); ?></td>
                    <td><?php echo e($record->phone); ?></td><td><?php echo e($record->email); ?></td>
                    <td><?php echo e($record->address); ?></td>
                    <td><?php echo e($record->is_active ? t('Active','সক্রিয়') : t('Inactive','নিষ্ক্রিয়')); ?></td><td><?php echo e($record->approval_status ?? '—'); ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <tr><td colspan="9" class="empty"><?php echo e(t('No matching customers found','কোনো কাস্টমার পাওয়া যায়নি')); ?></td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\configurations\customers\export-pdf.blade.php ENDPATH**/ ?>
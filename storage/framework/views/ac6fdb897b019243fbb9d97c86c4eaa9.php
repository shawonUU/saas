<?php $__env->startPush('styles'); ?>
<?php echo $__env->make('public.business.admin.configurations._workspace_styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.shared.list-ui.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
<div class="workspace-layout">
 <?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
 <div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
 <main class="workspace-content">
  <div class="cfg-heading"><div><h1><?php echo e(t('Activity Logs','কার্যক্রমের ইতিহাস')); ?></h1></div></div>
  <p style="color:var(--muted)"><?php echo e(t('Every recorded create, update and delete. Sensitive credentials are never logged.','সংরক্ষিত তৈরি, পরিবর্তন ও মুছে ফেলার ইতিহাস। গোপন পাসওয়ার্ড/টোকেন সংরক্ষিত হয় না।')); ?></p>
  <section class="cfg-panel ui-record-panel">
   <form method="GET" style="padding:14px;display:flex;gap:9px;flex-wrap:wrap">
    <input class="cfg-input" name="table" value="<?php echo e(request('table')); ?>" placeholder="<?php echo e(t('Table name','টেবিল')); ?>" style="max-width:220px">
    <select class="cfg-input" name="action" style="max-width:160px"><option value=""><?php echo e(t('All actions','সব কার্যক্রম')); ?></option><?php $__currentLoopData = ['created','updated','deleted']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $action): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($action); ?>" <?php if(request('action')===$action): echo 'selected'; endif; ?>><?php echo e(ucfirst($action)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select>
    <input class="cfg-input" name="business_date" type="date" value="<?php echo e(request('business_date')); ?>" style="max-width:180px">
    <select class="cfg-input" name="branch_filter" style="max-width:220px"><option value="all" <?php if($branchFilter==='all'): echo 'selected'; endif; ?>><?php echo e(t('All branches','সব শাখা')); ?></option><option value="unallocated" <?php if($branchFilter==='unallocated'): echo 'selected'; endif; ?>><?php echo e(t('Shared / unallocated','কেন্দ্রীয় / অনির্ধারিত')); ?></option><?php $__currentLoopData = $branchNames; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $id=>$name): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($id); ?>" <?php if($branchFilter===(string)$id): echo 'selected'; endif; ?>><?php echo e($name); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select>
    <button class="cfg-btn cfg-primary"><?php echo e(t('Filter','ফিল্টার')); ?></button>
    <a class="cfg-btn" href="<?php echo e(route('business.admin.settings.audit.activity-logs.index',['business'=>request()->route('business')])); ?>"><?php echo e(t('Reset','রিসেট')); ?></a>
   </form>
   <div class="cfg-table-scroll"><table class="cfg-table"><thead><tr><th><?php echo e(t('Time','সময়')); ?></th><th><?php echo e(t('Business date','বিজনেস তারিখ')); ?></th><th><?php echo e(t('Branch','শাখা')); ?></th><th><?php echo e(t('Table / Record','টেবিল / রেকর্ড')); ?></th><th><?php echo e(t('Action','অ্যাকশন')); ?></th><th><?php echo e(t('Changed by','পরিবর্তন করেছেন')); ?></th><th><?php echo e(t('Approval Status','অনুমোদনের অবস্থা')); ?></th><th data-admin-actions><?php echo e(t('Details','বিস্তারিত')); ?></th></tr></thead><tbody>
    <?php $__empty_1 = true; $__currentLoopData = $logs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr data-audit-table="<?php echo e($log->subject_table); ?>" data-audit-id="<?php echo e($log->subject_id); ?>"><td><?php echo e($log->created_at); ?></td><td><?php echo e($log->business_date ?? '—'); ?></td><td><?php echo e($log->branch_id ? ($branchNames[$log->branch_id] ?? '#'.$log->branch_id) : t('Unallocated','অনির্ধারিত')); ?></td><td><?php echo e($log->subject_table); ?> #<?php echo e($log->subject_id); ?></td><td><?php echo e(ucfirst($log->action)); ?></td><td><?php echo e($log->actor_name ?: ($log->actor_id ?: '—')); ?></td><td><?php echo $__env->make('portals.partials.approval-status',['approvalRecord'=>$log], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></td><td><button type="button" class="cfg-btn" data-audit-open="1"><?php echo e(t('View Log','লগ দেখুন')); ?></button></td></tr>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="8" class="cfg-empty"><?php echo e(t('No audit entries found.','লগ পাওয়া যায়নি।')); ?></td></tr><?php endif; ?>
   </tbody></table></div>
   <?php echo $__env->make('public.business.admin.shared.list-ui.pagination',['paginator'=>$logs], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
  </section>
 </main>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\settings\audit\activity-logs\index.blade.php ENDPATH**/ ?>
<?php $__env->startPush('styles'); ?>
<?php echo $__env->make('public.business.admin.configurations._workspace_styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.approval._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
<?php $key=request()->route('business'); ?>
<div class="workspace-layout approval-page">
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
<div class="ap-head"><div><small><?php echo e(t('Approval / Queue','অনুমোদন / তালিকা')); ?></small><h1><?php echo e(t('Pending Approvals','অপেক্ষারত অনুমোদন')); ?></h1><p><?php echo e(t('Each step is assigned to one named user, in sequence.','প্রতিটি ধাপ ক্রমানুসারে একজন নির্দিষ্ট ইউজারের দায়িত্বে থাকবে।')); ?></p></div><a class="ap-btn" href="<?php echo e(route('business.admin.approval.approval-workflows.index',['business'=>$key])); ?>"><?php echo e(t('Workflows','ওয়ার্কফ্লো')); ?></a></div>
<?php if($errors->any()): ?><div class="ap-notice ap-warning" role="alert"><strong><?php echo e(t('Review could not be saved.','সিদ্ধান্ত সংরক্ষণ হয়নি।')); ?></strong><ul><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div><?php endif; ?>
<section class="ap-card">
<form class="ap-toolbar" method="GET"><span style="margin-right:auto"><?php echo e($records->total()); ?> <?php echo e(t('matching records','রেকর্ড')); ?></span><select name="approval_status" class="ap-btn"><option value="Pending" <?php if(request('approval_status','Pending')==='Pending'): echo 'selected'; endif; ?>>Pending</option><?php $__currentLoopData = ['Approved','Rejected','Cancelled']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($status); ?>" <?php if(request('approval_status')===$status): echo 'selected'; endif; ?>><?php echo e($status); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select><button class="ap-btn primary" type="submit"><?php echo e(t('Filter','ফিল্টার')); ?></button><a class="ap-btn" href="<?php echo e(route('business.admin.approval.pending-approvals.index',['business'=>$key])); ?>"><?php echo e(t('Reset','রিসেট')); ?></a></form>
<div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>#</th><th><?php echo e(t('Workflow','ওয়ার্কফ্লো')); ?></th><th><?php echo e(t('Record','রেকর্ড')); ?></th><th><?php echo e(t('Requested by','আবেদনকারী')); ?></th><th><?php echo e(t('Step / Assigned to','ধাপ / দায়িত্বপ্রাপ্ত')); ?></th><th><?php echo e(t('Status','স্ট্যাটাস')); ?></th><th><?php echo e(t('Actions','অ্যাকশন')); ?></th></tr></thead><tbody>
<?php $__empty_1 = true; $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
    <?php $action = $actions[$item->id] ?? ['review'=>false,'cancel'=>false,'approver'=>'—']; ?>
    <tr data-audit-table="approval_requests" data-audit-id="<?php echo e($item->id); ?>">
        <td><?php echo e($item->id); ?><small><?php echo e($item->created_at?->format('d M Y H:i')); ?></small></td>
        <td><strong><?php echo e($item->workflow?->name ?? '—'); ?></strong></td>
        <td class="ap-record"><?php if($item->subject_table === 'approval_deferred_actions'): ?>
            <?php $queued = $deferredActions->get($item->id); ?>
            <strong><?php echo e($queued?->route_name ?? t('Deferred action','অপেক্ষমাণ কাজ')); ?></strong>
            <small><?php echo e(strtoupper((string)($queued?->action_type ?? 'write'))); ?> · <?php echo e(t('Not posted before final approval','শেষ অনুমোদনের আগে কোনো পোস্টিং নয়')); ?></small>
        <?php else: ?><strong><?php echo e($item->subject_table); ?> #<?php echo e($item->subject_id); ?></strong><?php endif; ?></td>
        <td><?php echo e($item->requested_by ?: t('System','সিস্টেম')); ?></td>
        <td><strong><?php echo e($item->current_step); ?> / <?php echo e($item->workflow?->steps?->count() ?? 1); ?></strong><small><?php echo e($action['approver']); ?></small></td>
        <td><span class="ap-badge <?php echo e(strtolower($item->approval_status)); ?>"><?php echo e($item->approval_status); ?></span></td>
        <td>
            <?php if($action['review'] || $action['cancel']): ?>
                <button type="button" class="ap-btn primary" data-ap-open="ap-decision-<?php echo e($item->id); ?>"><?php echo e($action['review'] ? t('Review','যাচাই') : t('Cancel Request','আবেদন বাতিল')); ?></button>
            <?php else: ?>
                <span class="ap-badge"><?php echo e($item->approval_status === 'Pending' ? t('Waiting for approver','অনুমোদনকারীর অপেক্ষায়') : t('Processed','নিষ্পত্তি')); ?></span>
            <?php endif; ?>
        </td>
    </tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
    <tr><td colspan="7"><?php echo e(t('No matching approval requests.','কোনো আবেদন পাওয়া যায়নি।')); ?></td></tr>
<?php endif; ?>
</tbody></table></div><div class="ap-pagination"><span><?php echo e($records->firstItem() ?? 0); ?>–<?php echo e($records->lastItem() ?? 0); ?> / <?php echo e($records->total()); ?></span><?php echo e($records->onEachSide(1)->links()); ?></div></section>
<?php $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <?php $action = $actions[$item->id] ?? ['review'=>false,'cancel'=>false,'approver'=>'—']; ?>
    <?php if($item->approval_status==='Pending' && ($action['review'] || $action['cancel'])): ?>
        <dialog class="ap-dialog" id="ap-decision-<?php echo e($item->id); ?>"><form method="POST" action="<?php echo e(route('business.admin.approval.pending-approvals.decision',['business'=>$key,'record'=>$item->id])); ?>">
            <?php echo csrf_field(); ?> <input type="hidden" name="_decision_record" value="<?php echo e($item->id); ?>">
            <div class="ap-dialog-head"><h2><?php echo e(t('Review approval request','অনুমোদনের আবেদন যাচাই')); ?> #<?php echo e($item->id); ?></h2><button type="button" class="ap-btn" data-ap-close aria-label="<?php echo e(t('Close','বন্ধ')); ?>">✕</button></div>
            <div class="ap-dialog-body">
                <div class="ap-note"><strong><?php echo e($item->workflow?->name); ?></strong> · <?php echo e($item->subject_table === 'approval_deferred_actions' ? ($deferredActions->get($item->id)?->route_name ?? 'Deferred') : $item->subject_table.' #'.$item->subject_id); ?><br><?php echo e(t('Step','ধাপ')); ?> <?php echo e($item->current_step); ?> / <?php echo e($item->workflow?->steps?->count() ?? 1); ?> · <?php echo e($action['approver']); ?></div>
                <label class="ap-field"><?php echo e(t('Decision','সিদ্ধান্ত')); ?><select name="decision" required>
                    <?php if($action['review']): ?><option value="Approved"><?php echo e(t('Approve','অনুমোদন')); ?></option><option value="Rejected"><?php echo e(t('Reject','প্রত্যাখ্যান')); ?></option><?php endif; ?>
                    <?php if($action['cancel']): ?><option value="Cancelled"><?php echo e(t('Cancel request','আবেদন বাতিল')); ?></option><?php endif; ?>
                </select></label>
                <label class="ap-field"><?php echo e(t('Reason / comment','কারণ / মন্তব্য')); ?><textarea name="comment" maxlength="2000"></textarea></label>
            </div>
            <div class="ap-dialog-footer"><button type="button" class="ap-btn" data-ap-close><?php echo e(t('Close','বন্ধ')); ?></button><button class="ap-btn primary" type="submit"><?php echo e(t('Confirm Decision','সিদ্ধান্ত নিশ্চিত করুন')); ?></button></div>
        </form></dialog>
    <?php endif; ?>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</main></div>
<?php $approvalDecisionReopen=old('_decision_record'); ?>
<?php $__env->startPush('scripts'); ?>
<script>(()=>{
    const reopen=<?php echo \Illuminate\Support\Js::from($approvalDecisionReopen)->toHtml() ?>;
    if(reopen)document.getElementById('ap-decision-'+reopen)?.showModal();
    document.querySelectorAll('[data-ap-open]').forEach(button=>button.addEventListener('click',()=>document.getElementById(button.dataset.apOpen)?.showModal()));
    document.querySelectorAll('[data-ap-close]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog')?.close()));
})();</script>
<?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/approval/pending-approvals/index.blade.php ENDPATH**/ ?>
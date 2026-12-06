<?php
    // Presentation only: never derive approval from Active, Paid, Posted or a business lifecycle status.
    $uiApproval = $approvalValue ?? data_get($approvalRecord ?? null, 'approval_status');
    if ($uiApproval instanceof \BackedEnum) $uiApproval = $uiApproval->value;
    $uiApproval = is_scalar($uiApproval) ? trim((string)$uiApproval) : '';
    $uiApprovalKey = strtolower($uiApproval);
    $uiApprovalLabels = ['approved'=>t('Approved','অনুমোদিত'),'pending'=>t('Pending','অপেক্ষমাণ'),'rejected'=>t('Rejected','প্রত্যাখ্যাত'),'cancelled'=>t('Cancelled','বাতিল'),'draft'=>t('Draft','খসড়া'),'legacy'=>t('Legacy','পুরোনো পদ্ধতি'),'not submitted'=>t('Not submitted','জমা হয়নি')];
    $uiApprovalTone = in_array($uiApprovalKey,['approved','pending','rejected','cancelled','draft'],true) ? $uiApprovalKey : 'neutral';
?>
<span class="ui-approval-status ui-approval-<?php echo e($uiApprovalTone); ?>" <?php if($uiApproval===''): ?> title="<?php echo e(t('No recorded approval status / not applicable','অনুমোদনের অবস্থা সংরক্ষিত নেই / প্রযোজ্য নয়')); ?>" <?php endif; ?>><?php echo e($uiApprovalLabels[$uiApprovalKey] ?? ($uiApproval!=='' ? $uiApproval : '—')); ?></span>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/portals/partials/approval-status.blade.php ENDPATH**/ ?>
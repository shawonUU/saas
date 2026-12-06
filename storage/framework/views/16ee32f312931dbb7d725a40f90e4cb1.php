<?php if(isset($financeScope)): ?>
<form class="ret-card" method="GET" action="<?php echo e(url()->current()); ?>" style="margin-bottom:12px">
 <div class="ret-grid">
  <div class="ret-field"><label><?php echo e(t('Report scope','রিপোর্টের শাখা')); ?></label><select class="ret-input" name="branch_filter"><?php $__currentLoopData = $financeScope['options']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $id=>$label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($id); ?>" <?php if((string)$id===(string)$financeScope['filter']): echo 'selected'; endif; ?>><?php echo e($label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
  <?php if($financeDates??false): ?>
   <?php if(($mode??'')!=='sheet'): ?><div class="ret-field"><label><?php echo e(t('Posted from','পোস্টের শুরুর তারিখ')); ?></label><input class="ret-input" type="date" name="from" value="<?php echo e(request('from')); ?>"></div><?php endif; ?>
   <div class="ret-field"><label><?php echo e(t('Posted through','পোস্টের শেষ তারিখ')); ?></label><input class="ret-input" type="date" name="to" value="<?php echo e(request('to')); ?>"></div>
  <?php endif; ?>
  <div class="ret-actions"><button class="ret-btn"><?php echo e(t('Apply','প্রয়োগ করুন')); ?></button><a class="ret-btn alt" href="<?php echo e(url()->current()); ?>"><?php echo e(t('Reset','রিসেট')); ?></a></div>
 </div>
 <p class="ret-help"><?php echo e(t('Current report scope','বর্তমান রিপোর্টের শাখা')); ?>: <strong><?php echo e($financeScope['label']); ?></strong>. <?php if(!$financeScope['consolidated']): ?><?php echo e(t('Only attributed records are included. Shared and historical unallocated balances are not apportioned to branches.','শুধু নির্ধারিত রেকর্ড অন্তর্ভুক্ত। কেন্দ্রীয় ও পুরোনো অনির্ধারিত ব্যালেন্স শাখায় ভাগ করা হয়নি।')); ?><?php else: ?><?php echo e(t('Includes historical and shared unallocated records.','পুরোনো ও কেন্দ্রীয় অনির্ধারিত রেকর্ড অন্তর্ভুক্ত।')); ?><?php endif; ?></p>
</form>
<?php endif; ?>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/retail/reports/_finance_scope.blade.php ENDPATH**/ ?>
<?php $__env->startSection('content'); ?>
<?php
 $stateLabels=['approved'=>t('Ready to receive','গ্রহণের জন্য প্রস্তুত'),'partially_received'=>t('Partially received','আংশিক গ্রহণ'),'received'=>t('Fully received','সম্পূর্ণ গ্রহণ')];
 $stateLabels['partial']=$stateLabels['partially_received'];
 $qty=static fn($value)=>rtrim(rtrim(number_format((float)$value,3,'.',''),'0'),'.');
?>
<div class="ret-page">
 <?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
 <?php echo $__env->make('public.business.admin.inventory.po-receive.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
 <?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
 <main class="workspace-content">
  <div class="ret-title"><div><h1><?php echo e(t('PO Receive','ক্রয় আদেশ গ্রহণ')); ?></h1><p><?php echo e(t('Receive approved purchase orders in full or in parts.','অনুমোদিত ক্রয় আদেশের পণ্য সম্পূর্ণ বা আংশিক গ্রহণ করুন।')); ?></p></div><?php if($canStockIn): ?><a class="ret-btn alt" href="<?php echo e(route('business.admin.inventory.stock-in.index')); ?>"><?php echo e(t('Direct Stock In','সরাসরি স্টক ইন')); ?></a><?php endif; ?></div>
  <?php if(session('success')): ?><div class="ret-toast" role="status"><?php echo e(session('success')); ?></div><?php endif; ?>
  <?php if($errors->any()): ?><div class="ret-error" role="alert"><?php echo e($errors->first()); ?></div><?php endif; ?>
  <form method="GET" class="ret-card po-receive-filter">
   <div><label for="po-receive-search"><?php echo e(t('Purchase order number','ক্রয় আদেশ নম্বর')); ?></label><input class="ret-input" id="po-receive-search" name="q" value="<?php echo e(is_scalar(request('q'))?request('q'):''); ?>" placeholder="<?php echo e(t('Search PO number','ক্রয় আদেশ নম্বর খুঁজুন')); ?>" maxlength="100"></div>
   <div><label for="po-receive-status"><?php echo e(t('Receiving status','গ্রহণের অবস্থা')); ?></label><select class="ret-input" id="po-receive-status" name="status"><?php $__currentLoopData = ['open'=>t('Awaiting receipt','গ্রহণ বাকি'),'partial'=>t('Partially received','আংশিক গ্রহণ'),'received'=>t('Fully received','সম্পূর্ণ গ্রহণ'),'all'=>t('All approved orders','সব অনুমোদিত আদেশ')]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value=>$label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($value); ?>" <?php if($statusFilter===$value): echo 'selected'; endif; ?>><?php echo e($label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
   <div><label for="po-receive-size"><?php echo e(t('Per page','প্রতি পাতায়')); ?></label><select class="ret-input" id="po-receive-size" name="per_page"><?php $__currentLoopData = [15,25,50,100]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $size): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($size); ?>" <?php if($records->perPage()===$size): echo 'selected'; endif; ?>><?php echo e($size); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
   <div class="ret-actions"><button class="ret-btn" type="submit"><?php echo e(t('Filter','ফিল্টার')); ?></button><a class="ret-btn alt" href="<?php echo e(route('business.admin.inventory.po-receive.index')); ?>"><?php echo e(t('Reset','রিসেট')); ?></a></div>
  </form>
  <section class="ret-card">
   <div class="po-receive-head"><h2><?php echo e(t('Purchase orders','ক্রয় আদেশ')); ?></h2><span class="po-receive-help"><?php echo e($records->total()); ?> <?php echo e(t('orders','টি আদেশ')); ?></span></div>
   <p class="po-receive-help"><?php echo e(t('Open an order to see received, pending and available quantities.','গ্রহণ করা, অনুমোদনের অপেক্ষায় থাকা ও উপলব্ধ পরিমাণ দেখতে আদেশ খুলুন।')); ?></p>
   <div class="ret-table-wrap" style="margin-top:16px"><table class="ret-table po-receive-table"><thead><tr><th><?php echo e(t('Purchase order','ক্রয় আদেশ')); ?></th><th><?php echo e(t('Supplier','সরবরাহকারী')); ?></th><th><?php echo e(t('Warehouse','গুদাম')); ?></th><th><?php echo e(t('Received / ordered','গ্রহণ / আদেশ')); ?></th><th><?php echo e(t('Value','মূল্য')); ?></th><th><?php echo e(t('Status','অবস্থা')); ?></th><th data-admin-actions><?php echo e(t('Actions','অ্যাকশন')); ?></th></tr></thead><tbody>
   <?php $__empty_1 = true; $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $po): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
    <?php $supplier=$suppliers[$po->supplier_id]??null; ?>
    <tr data-audit-table="purchase_orders" data-audit-id="<?php echo e($po->id); ?>"><td><span class="po-reference"><?php echo e($po->po_no); ?></span><span class="po-receive-help" style="display:block"><?php echo e($po->created_at?->format('d M Y')); ?></span><div class="po-receive-mobile"><span><?php echo e($supplier?t($supplier->name,$supplier->name_bn):'—'); ?></span><span><?php echo e($qty($po->total_received)); ?> / <?php echo e($qty($po->total_ordered)); ?> · <?php echo e($stateLabels[$po->status]); ?></span><span><?php echo e(number_format((float)$po->total,2)); ?></span></div></td><td><?php echo e($supplier?t($supplier->name,$supplier->name_bn):'—'); ?></td><td><?php echo e($po->warehouse?t($po->warehouse->name,$po->warehouse->name_bn):'—'); ?></td><td><?php echo e($qty($po->total_received)); ?> / <?php echo e($qty($po->total_ordered)); ?></td><td><?php echo e(number_format((float)$po->total,2)); ?></td><td><span class="po-receive-badge <?php echo e($po->status==='received'?'good':'wait'); ?>"><?php echo e($stateLabels[$po->status]); ?></span></td><td><a class="ret-btn alt" href="<?php echo e(route('business.admin.inventory.po-receive.show',['record'=>$po->id])); ?>"><?php echo e(t('Details','বিস্তারিত')); ?></a></td></tr>
   <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="7" class="po-receive-empty"><?php echo e(t('No approved purchase orders match this filter.','এই ফিল্টারে কোনো অনুমোদিত ক্রয় আদেশ পাওয়া যায়নি।')); ?></td></tr><?php endif; ?>
   </tbody></table></div>
   <?php echo $__env->make('public.business.admin.shared.list-ui.pagination',['paginator'=>$records], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
  </section>
 </main>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\inventory\po-receive\index.blade.php ENDPATH**/ ?>
<?php $__env->startSection('content'); ?>
<div class="ret-page listui-page dlv-page">
<?php echo $__env->make('public.business.admin.logistics.delivery.delivery-list.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
 <header class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle aria-label="<?php echo e(t('Open navigation','নেভিগেশন খুলুন')); ?>">☰</button><div class="cfg-eyebrow"><?php echo e(t('Delivery & Logistics','ডেলিভারি ও লজিস্টিকস')); ?></div><h1><?php echo e(t('Delivery workspace','ডেলিভারি ব্যবস্থাপনা')); ?></h1><p><?php echo e(t('Orders arrive here when Sales marks them Ready for Delivery. Pack, assign and dispatch from one place.','সেলস থেকে ডেলিভারির জন্য প্রস্তুত করলে অর্ডার এখানে আসবে। এখান থেকে প্যাকিং, বাহক নির্ধারণ ও ডেলিভারি করুন।')); ?></p></div></header>
 <div class="dlv-stats">
 <?php $__currentLoopData = ['ready','packed','shipped','failed']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
 <a class="dlv-stat" href="<?php echo e(request()->fullUrlWithQuery(['state'=>$value,'page'=>null])); ?>" aria-current="<?php echo e($state===$value?'true':'false'); ?>"><small><?php echo e($labels[$value]); ?></small><strong><?php echo e((int)($summary['states'][$value]->orders_count??0)); ?></strong><small><?php echo e(t('Open queue','তালিকা দেখুন')); ?> →</small></a>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
 </div>
 <?php echo $__env->make('public.business.admin.logistics.delivery.delivery-list.filters', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
 <section class="cfg-panel ret-list-card">
 <?php echo $__env->make('public.business.admin.logistics.delivery.delivery-list.toolbar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
 <div class="ret-table-wrap"><table class="ret-table dlv-table dlv-mobile-table"><thead><tr>
  <th><a href="<?php echo e(request()->fullUrlWithQuery(['sort'=>'order_no','dir'=>request('dir')==='asc'?'desc':'asc','page'=>1])); ?>"><?php echo e(t('Order','অর্ডার')); ?></a></th>
  <th><?php echo e(t('Recipient','প্রাপক')); ?></th><th><?php echo e(t('Courier / rider','কুরিয়ার / রাইডার')); ?></th><th><?php echo e(t('Delivery status','ডেলিভারির অবস্থা')); ?></th>
  <th><?php echo e(t('Outstanding','বকেয়া')); ?></th><th><?php echo e(t('Ready since','প্রস্তুত হওয়ার সময়')); ?></th><th><?php echo e(t('Actions','অ্যাকশন')); ?></th>
 </tr></thead><tbody>
 <?php $__empty_1 = true; $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $record): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
 <tr data-audit-table="orders" data-audit-id="<?php echo e($record->id); ?>">
  <td><a class="dlv-person" href="<?php echo e(route($routePrefix.'.show',['record'=>$record->id])); ?>"><?php echo e($record->order_no); ?></a><span class="dlv-meta"><?php echo e($record->channel==='online'?t('Online','অনলাইন'):t('Admin','অ্যাডমিন')); ?> · <?php echo e($record->created_at?->format('d M Y')); ?></span><?php echo $__env->make('public.business.admin.logistics.delivery.delivery-list.mobile-summary',['showCustomer'=>true,'showReceipts'=>false], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></td>
  <td><span class="dlv-person"><?php echo e($record->customer_name ?: t('No name','নাম নেই')); ?></span><span class="dlv-meta"><?php echo e($record->customer_phone ?: '—'); ?></span></td>
  <td><?php echo e($record->delivery_method==='own_rider'?($record->rider_name?:t('Assign a rider','রাইডার নির্ধারণ করুন')):($record->courier_name?:t('Assign a courier','কুরিয়ার নির্ধারণ করুন'))); ?><span class="dlv-meta"><?php echo e($record->delivery_method==='own_rider'?$record->rider_phone:$record->tracking_number); ?></span></td>
  <td><span class="dlv-badge" data-state="<?php echo e($record->delivery_status); ?>"><?php echo e($labels[$record->delivery_status]??$record->delivery_status); ?></span><?php if(isset($pendingDelivery[$record->id])): ?><span class="dlv-meta"><?php echo e(t('Change awaiting approval','পরিবর্তন অনুমোদনের অপেক্ষায়')); ?></span><?php endif; ?> <?php if($record->delivery_failure_reason): ?><span class="dlv-meta"><?php echo e(\Illuminate\Support\Str::limit($record->delivery_failure_reason,80)); ?></span><?php endif; ?></td>
  <td class="dlv-amount"><strong><?php echo e(number_format(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::due($record),2)); ?></strong><span class="dlv-meta"><?php echo e(t('Order total','অর্ডারের মোট')); ?> <?php echo e(number_format((float)$record->total,2)); ?></span></td>
  <td><?php echo e($record->delivery_ready_at?->format('d M Y, h:i A') ?: '—'); ?></td>
  <td><a class="ret-btn alt" href="<?php echo e(route($routePrefix.'.show',['record'=>$record->id])); ?>"><?php echo e(($permissions['update']??false)?t('Manage','পরিচালনা'):t('View','দেখুন')); ?></a></td>
 </tr>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
 <tr><td colspan="7"><div class="dlv-empty"><strong><?php echo e(t('No deliveries in this queue.','এই তালিকায় কোনো ডেলিভারি নেই।')); ?></strong><p><?php echo e(t('Open an approved delivery order in Sales and choose Ready for Delivery, or adjust your filters.','সেলস থেকে অনুমোদিত ডেলিভারি অর্ডার খুলে ডেলিভারির জন্য প্রস্তুত করুন অথবা ফিল্টার পরিবর্তন করুন।')); ?></p></div></td></tr>
 <?php endif; ?>
 </tbody></table></div>
 <?php echo $__env->make('public.business.admin.shared.list-ui.pagination',['paginator'=>$records], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
 </section>
</main></div>
<?php echo $__env->make('public.business.admin.shared.list-ui.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\logistics\delivery\delivery-list\index.blade.php ENDPATH**/ ?>
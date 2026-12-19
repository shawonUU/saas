<?php
 $counts=$kitchenByOrder[$order->id]??[];
 $kitchenState=\App\Services\Public\Business\Admin\Sales\Orders\OrderWorkspace::kitchenLabel($counts);
 $isRestaurant=$order->order_type==='restaurant';
 $isDelivery=$order->service_type==='delivery'||($order->channel==='online'&&!$order->service_type);
 $isPosted=$order->status==='confirmed'&&$order->approval_status==='Approved'&&($order->posting_status==='posted'||($order->posting_status===null&&$order->approval_input===null));
 $activeRestaurantDraft=$isRestaurant&&$order->status==='draft'&&$order->approval_input===null&&$order->posting_status===null;
 $canPrepare=($canKitchen??false)&&($salesPermissions['update']??false)&&($isPosted||$activeRestaurantDraft)&&$order->delivery_status==='pending';
 $hasUnsent=($counts['not_sent']??0)>0||($counts['draft']??0)>0;
 $kitchenReady=in_array($kitchenState,['not_sent','ready','served'],true)&&!($isRestaurant&&app(\App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantWorkflow::class)->forOrder($order)['kitchen_mode']==='required'&&$kitchenState==='not_sent');
?>
<div class="order-actions">
 <?php if (! ($detailPage??false)): ?>
  <?php if($canOrders??false): ?><a class="ret-btn alt" href="<?php echo e(route('business.admin.sales.orders.show',['order'=>$order->id])); ?>"><?php echo e(t('Details','বিস্তারিত')); ?></a><?php endif; ?>
 <?php endif; ?>
 <?php if($canOrders??false): ?>
  <a class="ret-btn alt" data-admin-icon="print" data-order-print
     data-print-order="<?php echo e($order->order_no); ?>"
     data-print-invoice="<?php echo e(route('business.admin.sales.orders.print',['order'=>$order->id,'document'=>'invoice'])); ?>"
     data-print-challan="<?php echo e(route('business.admin.sales.orders.print',['order'=>$order->id,'document'=>'challan'])); ?>"
     data-print-bill="<?php echo e(route('business.admin.sales.orders.print',['order'=>$order->id,'document'=>'bill'])); ?>"
     href="<?php echo e(route('business.admin.sales.orders.print',['order'=>$order->id,'document'=>'invoice'])); ?>"
     target="_blank" rel="noopener" aria-haspopup="dialog" aria-controls="order-print-dialog"><?php echo e(t('Print','প্রিন্ট')); ?></a>
 <?php endif; ?>
 <?php if($order->channel==='online'&&($canOnline??false)&&($onlinePermissions['update']??false)&&$order->status==='draft'&&$order->approval_status==='Pending'&&$order->posting_status==='not_posted'): ?>
  <form method="POST" data-order-submit action="<?php echo e(route('business.admin.ecommerce.online-orders.online-order-list.submit',['order'=>$order->id])); ?>"><?php echo csrf_field(); ?><input type="hidden" name="branch_context_id" value="<?php echo e(request()->attributes->get('current_branch')?->id); ?>"><button class="ret-btn" type="submit"><?php echo e(t('Submit approval','অনুমোদনে পাঠান')); ?></button></form>
 <?php endif; ?>
 <?php if($canPrepare&&$hasUnsent): ?>
  <form method="POST" data-order-submit action="<?php echo e(route('business.admin.sales.orders.send-kot',['order'=>$order->id])); ?>"><?php echo csrf_field(); ?><input type="hidden" name="branch_context_id" value="<?php echo e(request()->attributes->get('current_branch')?->id); ?>"><input type="hidden" name="version" value="<?php echo e($order->restaurant_version); ?>"><button class="ret-btn alt" type="submit"><?php echo e(t('Send KOT','KOT পাঠান')); ?></button></form>
 <?php endif; ?>
 <?php if(($salesPermissions['update']??false)&&$isPosted&&$isDelivery&&$order->delivery_status==='pending'&&$kitchenReady): ?>
  <form method="POST" data-order-submit action="<?php echo e(route('business.admin.sales.orders.ready-delivery',['order'=>$order->id])); ?>"><?php echo csrf_field(); ?><input type="hidden" name="branch_context_id" value="<?php echo e(request()->attributes->get('current_branch')?->id); ?>"><button class="ret-btn" type="submit"><?php echo e(t('Ready for Delivery','ডেলিভারির জন্য প্রস্তুত')); ?></button></form>
 <?php endif; ?>
 <?php if(($canLogistics??false)&&$isDelivery&&$order->delivery_status!=='pending'): ?>
  <a class="ret-btn alt" href="<?php echo e(route('business.admin.logistics.delivery.delivery-list.index',['q'=>$order->order_no])); ?>"><?php echo e(t('Delivery','ডেলিভারি')); ?></a>
 <?php endif; ?>
 <?php if(($detailPage??false)&&$canOrders&&$kitchenState!=='not_sent'): ?><a class="ret-btn alt" target="_blank" rel="noopener" href="<?php echo e(route('business.admin.sales.orders.kot',['order'=>$order->id])); ?>"><?php echo e(t('Print KOT','KOT প্রিন্ট')); ?></a><?php endif; ?>
 <?php if(($detailPage??false)&&$isRestaurant&&($canRestaurant??false)): ?><a class="ret-btn alt" href="<?php echo e(route('business.admin.sales.restaurant-pos.index',['order'=>$order->id])); ?>"><?php echo e(t('Open POS','পস খুলুন')); ?></a><?php endif; ?>
 <?php if(($detailPage??false)&&$order->channel==='online'&&($canOnline??false)): ?><a class="ret-btn alt" href="<?php echo e(route('business.admin.ecommerce.online-orders.online-order-list.show',['order'=>$order->id])); ?>"><?php echo e(t('Customer requests','গ্রাহকের আবেদন')); ?></a><?php endif; ?>
 <?php if(($detailPage??false)&&($returnPermissions['create']??false)&&$isPosted): ?><a class="ret-btn alt" href="<?php echo e(route('business.admin.sales.returns.create',['order_id'=>$order->id])); ?>"><?php echo e(t('Create Return','রিটার্ন তৈরি')); ?></a><?php endif; ?>
</div>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\partials\actions.blade.php ENDPATH**/ ?>
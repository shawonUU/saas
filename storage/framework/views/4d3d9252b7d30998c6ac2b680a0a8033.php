<?php $__env->startSection('content'); ?>
<div class="ret-page listui-page"><?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow"><?php echo e(t('Delivery & Logistics','ডেলিভারি ও লজিস্টিকস')); ?> / <?php echo e(t('Delivery','ডেলিভারি')); ?></div><h1><?php echo e(t('Order Fulfillment','অর্ডার ডেলিভারি')); ?></h1><p><?php echo e(t('Business workspace','বিজনেস ওয়ার্কস্পেস')); ?></p></div></div>
<?php if(session('success')): ?><div class="ret-toast"><?php echo e(session('success')); ?></div><?php endif; ?>
<?php if($errors->any()): ?><div class="ret-error"><?php echo e($errors->first()); ?></div><?php endif; ?>
<div class="ret-card"><a class="ret-btn" href="<?php echo e(route(request()->routeIs('business.admin.logistics.*')?'business.admin.logistics.courier.courier-booking.index':'business.admin.ecommerce.online-orders.fulfillment.courier.index')); ?>"><?php echo e(t('Pathao Courier Bookings','পাঠাও কুরিয়ার বুকিং')); ?></a></div>
<?php $columns=['order_no'=>'Order','customer_name'=>'Customer','customer_phone'=>'Phone','total'=>'Total','delivery_status'=>'Status','tracking_number'=>'Tracking','created_at'=>'Created'];$rowActions='public.business.admin.retail._rows.delivery'; ?> <?php echo $__env->make('public.business.admin.retail._table', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</main></div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/retail/delivery/index.blade.php ENDPATH**/ ?>
<nav class="order-nav" aria-label="<?php echo e(t('Sales orders','বিক্রয় অর্ডার')); ?>">
 <?php if(($canCreateMenu ?? false) && ($createPermissions['create'] ?? false) && ($salesPermissions['create'] ?? false)): ?>
  <a class="ret-btn <?php echo e(request()->routeIs('business.admin.sales.create-order.*','business.admin.sales.orders.create') ? '' : 'alt'); ?>" href="<?php echo e(route('business.admin.sales.create-order.index')); ?>">+ <?php echo e(t('Create Order','অর্ডার তৈরি')); ?></a>
 <?php endif; ?>
 <?php if($canOrders ?? false): ?><a class="ret-btn <?php echo e(request()->routeIs('business.admin.sales.orders.index') ? '' : 'alt'); ?>" href="<?php echo e(route('business.admin.sales.orders.index')); ?>"><?php echo e(t('All Orders','সকল অর্ডার')); ?></a><?php endif; ?>
 <?php if($canOnlineList ?? false): ?><a class="ret-btn <?php echo e(request()->routeIs('business.admin.sales.online-orders.*') ? '' : 'alt'); ?>" href="<?php echo e(route('business.admin.sales.online-orders.index')); ?>"><?php echo e(t('Online Orders','অনলাইন অর্ডার')); ?></a><?php endif; ?>
</nav>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\partials\navigation.blade.php ENDPATH**/ ?>
<?php $__env->startSection('content'); ?>
<div class="ret-page listui-page"><?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.shared.list-ui.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content"><div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow"><?php echo e(t('Inventory','ইনভেন্টরি')); ?> / <?php echo e(t('Warehouses','গুদাম')); ?></div><h1><?php echo e(t("Warehouses","গুদামসমূহ")); ?></h1><p><?php echo e(t('Business workspace','বিজনেস ওয়ার্কস্পেস')); ?></p></div></div>
<?php if(session('success')): ?><div class="ret-toast"><?php echo e(session('success')); ?></div><?php endif; ?>
<?php if($errors->any()): ?><div class="ret-error"><?php echo e($errors->first()); ?></div><?php endif; ?>
<div class="listui-add"><button type="button" class="ret-btn" data-listui-open="listui-create">+ <?php echo e(t('Add Warehouse','গুদাম যোগ')); ?></button></div>
<div class="cfg-modal listui-overlay" id="listui-create" data-listui-modal <?php if($errors->any()): ?> data-listui-reopen="1" <?php endif; ?> hidden>
 <div class="cfg-dialog listui-dialog" role="dialog" aria-modal="true" aria-labelledby="listui-create-title" tabindex="-1">
  <div class="cfg-dialog-header listui-dialog-head"><h2 id="listui-create-title"><?php echo e(t('Add Warehouse','গুদাম যোগ')); ?></h2><button type="button" class="cfg-dialog-close listui-dialog-close" data-listui-close aria-label="<?php echo e(t('Close','বন্ধ')); ?>">×</button></div>
  <div class="listui-dialog-body"><form class="ret-card" method="POST" action="<?php echo e(route('business.admin.settings.locations.warehouses.store')); ?>"><?php echo csrf_field(); ?><div class="ret-grid"><div class="ret-field"><label>Code</label><input class="ret-input" name="code" required></div><div class="ret-field"><label><?php echo e(t('Warehouse Name','গুদামের নাম')); ?></label><input class="ret-input" name="name" required></div></div><button class="ret-btn" style="margin-top:12px"><?php echo e(t('Create Warehouse','গুদাম তৈরি')); ?></button></form></div>
 </div>
</div><?php $columns=['code'=>'Code','name'=>'Name','is_default'=>'Default','is_active'=>'Active']; ?> <?php echo $__env->make('public.business.admin.retail._table', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</main></div>
<?php echo $__env->make('public.business.admin.shared.list-ui.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\retail\warehouses\index.blade.php ENDPATH**/ ?>
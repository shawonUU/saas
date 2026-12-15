<?php $__env->startSection('content'); ?>
<div class="ret-page listui-page">
<?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.shared.list-ui.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
 <div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow"><?php echo e(t('Delivery & Logistics','ডেলিভারি ও লজিস্টিকস')); ?> / <?php echo e(t('Courier','কুরিয়ার')); ?></div><h1><?php echo e(t('Courier Bookings','কুরিয়ার বুকিং')); ?></h1><p><?php echo e(t('Book only approved online orders. Check the merchant panel before retrying an unknown booking.','শুধু অনুমোদিত অনলাইন অর্ডার বুক করুন; অজানা ফলাফল হলে merchant panel যাচাই করুন।')); ?></p></div></div>
 <?php if(session('success')): ?><div class="ret-toast"><?php echo e(session('success')); ?></div><?php endif; ?>
 <?php if($errors->any()): ?><div class="ret-error" role="alert"><?php echo e($errors->first()); ?></div><?php endif; ?>
 <?php $courierSubmittingText=t('Submitting… Check provider if uncertain.','পাঠানো হচ্ছে… ফল অনিশ্চিত হলে যাচাই করুন।'); ?>
 <div class="listui-add"><button type="button" class="ret-btn" data-listui-open="listui-create" <?php if(!$integrations||$orders->isEmpty()): echo 'disabled'; endif; ?>>+ <?php echo e(t('Book courier','কুরিয়ার বুকিং')); ?></button></div>
 <div class="cfg-modal listui-overlay" id="listui-create" data-listui-modal <?php if($errors->any()): ?> data-listui-reopen="1" <?php endif; ?> hidden>
 <div class="cfg-dialog listui-dialog" role="dialog" aria-modal="true" aria-labelledby="courier-create-title" tabindex="-1"><div class="cfg-dialog-header listui-dialog-head"><h2 id="courier-create-title"><?php echo e(t('Book a courier pickup','কুরিয়ার পিকআপ বুক করুন')); ?></h2><button type="button" class="cfg-dialog-close" data-listui-close aria-label="<?php echo e(t('Close','বন্ধ')); ?>">×</button></div>
 <div class="listui-dialog-body">
  <form method="POST" action="<?php echo e(route(request()->routeIs('business.admin.logistics.*')?'business.admin.logistics.courier.courier-booking.book':'business.admin.ecommerce.online-orders.fulfillment.courier.book')); ?>" id="courier-book-form"><?php echo csrf_field(); ?>
   <div class="ret-grid">
    <div class="ret-field"><label><?php echo e(t('Approved online order','অনুমোদিত অনলাইন অর্ডার')); ?></label><select class="ret-input" name="order_id" required><?php $__currentLoopData = $orders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $order): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($order->id); ?>" <?php if(request('order_id')==$order->id): echo 'selected'; endif; ?>><?php echo e($order->order_no); ?> · <?php echo e($order->customer_name); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
    <div class="ret-field"><label><?php echo e(t('Courier provider','কুরিয়ার প্রোভাইডার')); ?></label><select class="ret-input" name="provider" id="courier-provider" required><?php $__currentLoopData = $integrations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $provider): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($provider); ?>"><?php echo e(strtoupper($provider)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
    <div class="ret-field" data-provider-pathao><label><?php echo e(t('Pathao City ID','পাঠাও শহর আইডি')); ?></label><input class="ret-input" name="recipient_city" type="number" min="1"></div>
    <div class="ret-field" data-provider-pathao><label><?php echo e(t('Pathao Zone ID','পাঠাও জোন আইডি')); ?></label><input class="ret-input" name="recipient_zone" type="number" min="1"></div>
    <div class="ret-field" data-provider-pathao><label><?php echo e(t('Pathao Area ID (optional)','পাঠাও এরিয়া আইডি (ঐচ্ছিক)')); ?></label><input class="ret-input" name="recipient_area" type="number" min="1"></div>
    <div class="ret-field" data-provider-redx><label><?php echo e(t('REDX Delivery Area ID','রেডএক্স ডেলিভারি এরিয়া আইডি')); ?></label><input class="ret-input" name="delivery_area_id" type="number" min="1"></div>
    <div class="ret-field" data-provider-redx><label><?php echo e(t('REDX Delivery Area Name','রেডএক্স এরিয়ার নাম')); ?></label><input class="ret-input" name="delivery_area" maxlength="180"></div>
    <div class="ret-field"><label><?php echo e(t('Weight (kg)','ওজন (কেজি)')); ?></label><input class="ret-input" type="number" name="item_weight" min="0.1" max="50" step="0.1" value="0.5" required></div>
    <div class="ret-field"><label><?php echo e(t('Instructions','নির্দেশনা')); ?></label><input class="ret-input" name="instruction" maxlength="255"></div>
   </div>
   <p class="ret-help"><?php echo e(t('Parcel creation is an external action. Never retry an unknown result before checking your courier dashboard.','পার্সেল বুকিং বাহ্যিক কাজ; Unknown হলে merchant panel যাচাই ছাড়া আবার পাঠাবেন না।')); ?></p>
   <button type="submit" class="ret-btn" style="margin-top:12px"><?php echo e(t('Confirm courier booking','কুরিয়ার বুকিং নিশ্চিত করুন')); ?></button>
  </form>
 </div></div></div>
 <?php $columns=['order_id'=>'Order','provider'=>'Courier','consignment_id'=>'Tracking','status'=>'Status','created_at'=>'Created'];$rowActions='public.business.admin.retail._rows.courier'; ?>
 <?php echo $__env->make('public.business.admin.retail._table', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</main></div>
<?php echo $__env->make('public.business.admin.shared.list-ui.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<script>
(function(){
const form=document.getElementById('courier-book-form');if(!form)return;
const provider=form.querySelector('#courier-provider');
function update(){const selected=provider.value;['pathao','redx'].forEach(type=>{form.querySelectorAll('[data-provider-'+type+']').forEach(row=>{const show=type===selected;row.hidden=!show;row.querySelectorAll('input').forEach(input=>{input.required=show&&!(input.name==='recipient_area');input.disabled=!show;});});});}
provider.addEventListener('change',update);update();
form.addEventListener('submit',()=>{const button=form.querySelector('button[type=submit]');button.disabled=true;button.textContent=<?php echo \Illuminate\Support\Js::from($courierSubmittingText)->toHtml() ?>;});
})();
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/retail/courier/index.blade.php ENDPATH**/ ?>
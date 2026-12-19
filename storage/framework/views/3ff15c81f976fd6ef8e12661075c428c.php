<?php $__env->startSection('content'); ?>
<div class="ret-page listui-page">
<?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
 <div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow"><?php echo e(t('Settings','সেটিংস')); ?> / <?php echo e(t('Integrations','ইন্টিগ্রেশন')); ?></div><h1><?php echo e(t('Payment & Delivery Providers','পেমেন্ট ও ডেলিভারি প্রোভাইডার')); ?></h1><p><?php echo e(t('Connect each business securely. Secrets are never displayed again.','প্রতি ব্যবসার API তথ্য এনক্রিপ্টেড থাকে; গোপন তথ্য আবার দেখানো হয় না।')); ?></p></div></div>
 <?php if(session('success')): ?><div class="ret-toast"><?php echo e(session('success')); ?></div><?php endif; ?>
 <?php if(session('error')): ?><div class="ret-error" role="alert"><?php echo e(session('error')); ?></div><?php endif; ?>
 <?php if($errors->any()): ?><div class="ret-error" role="alert"><?php echo e($errors->first()); ?></div><?php endif; ?>
 <style>
 .ig-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:15px}.ig-card{background:var(--white,#fff);border:1px solid var(--border,#dbe1ed);padding:20px;border-radius:16px;box-shadow:0 9px 30px rgba(20,25,55,.035)}.ig-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:16px}.ig-head h2{font-size:18px;margin:0;color:var(--text,#172333)}.ig-tag{display:inline-flex;padding:5px 10px;border-radius:30px;background:rgba(74,222,128,.12);color:var(--text,#172333);font-size:11px;font-weight:700;border:1px solid rgba(74,222,128,.3)}.ig-tag.off{background:rgba(148,163,184,.08);border-color:var(--border,#ddd)}.ig-fields{display:grid;grid-template-columns:1fr 1fr;gap:11px}.ig-fields label{display:block;font-size:12px;font-weight:650;color:var(--text,#172333);margin-bottom:6px}.ig-fields .ret-field{margin:0;min-width:0}.ig-fields .wide{grid-column:1/-1}.ig-fields input,.ig-fields select{width:100%;min-width:0}.ig-actions{display:flex;justify-content:space-between;gap:8px;margin-top:16px;flex-wrap:wrap}.ig-hint{font-size:12px;line-height:1.55;color:var(--muted,#64748b)}@media(max-width:480px){.ig-fields{grid-template-columns:1fr}.ig-fields .wide{grid-column:1}}
 </style>
 <div class="ig-cards">
  <?php
   $providers=[
   'sslcommerz'=>['SSLCommerz',t('Online checkout payments','অনলাইন চেকআউট পেমেন্ট')],
   'pathao'=>['Pathao Courier',t('Merchant pickup & delivery','মার্চেন্ট কুরিয়ার')],
   'redx'=>['REDX Courier',t('Parcel delivery & tracking','পার্সেল ডেলিভারি ও ট্র্যাকিং')]
   ];
  ?>
  <?php $__currentLoopData = $providers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $provider=>$details): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
   <?php $row=$integrations->get($provider);$settings=$row?->settings??[];$sandbox=$settings['sandbox']??true; ?>
   <section class="ig-card" aria-labelledby="ig-<?php echo e($provider); ?>">
    <header class="ig-head"><div><h2 id="ig-<?php echo e($provider); ?>"><?php echo e($details[0]); ?></h2><p class="ig-hint"><?php echo e($details[1]); ?></p></div><span class="ig-tag <?php echo e($row?->is_active?'':'off'); ?>"><?php echo e($row?->is_active?t('Connected','সংযুক্ত'):t('Disabled','বন্ধ')); ?></span></header>
    <form method="POST" action="<?php echo e(route('business.admin.settings.integrations.api-keys.store')); ?>" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="provider" value="<?php echo e($provider); ?>">
     <div class="ig-fields">
      <?php if($provider==='sslcommerz'): ?>
       <div class="ret-field wide"><label for="ssl-id"><?php echo e(t('Merchant Store ID','মার্চেন্ট স্টোর আইডি')); ?></label><input class="ret-input" id="ssl-id" name="store_id" value="<?php echo e($settings['store_id']??''); ?>" placeholder="Store ID"></div>
       <div class="ret-field wide"><label for="ssl-pass"><?php echo e(t('Store Password','স্টোর পাসওয়ার্ড')); ?></label><input class="ret-input" id="ssl-pass" name="store_password" type="password" autocomplete="new-password" placeholder="<?php echo e(!empty($settings['store_password'])?t('Leave blank to keep saved secret','আগের পাসওয়ার্ড রাখতে খালি রাখুন'):'••••••••'); ?>"></div>
      <?php elseif($provider==='pathao'): ?>
       <div class="ret-field"><label><?php echo e(t('Client ID','ক্লায়েন্ট আইডি')); ?></label><input class="ret-input" name="client_id" value="<?php echo e($settings['client_id']??''); ?>"></div>
       <div class="ret-field"><label><?php echo e(t('Client Secret','ক্লায়েন্ট সিক্রেট')); ?></label><input class="ret-input" name="client_secret" type="password" autocomplete="new-password" placeholder="<?php echo e(t('Leave blank to keep','আগেরটি রাখতে খালি')); ?>"></div>
       <div class="ret-field"><label><?php echo e(t('Merchant Email','মার্চেন্ট ইমেইল')); ?></label><input class="ret-input" name="username" value="<?php echo e($settings['username']??''); ?>"></div>
       <div class="ret-field"><label><?php echo e(t('Merchant Password','মার্চেন্ট পাসওয়ার্ড')); ?></label><input class="ret-input" name="password" type="password" autocomplete="new-password" placeholder="<?php echo e(t('Leave blank to keep','আগেরটি রাখতে খালি')); ?>"></div>
       <div class="ret-field"><label><?php echo e(t('Pickup Store ID','পিকআপ স্টোর আইডি')); ?></label><input class="ret-input" name="pathao_store_id" type="number" min="1" value="<?php echo e($settings['pathao_store_id']??''); ?>"></div>
       <div class="ret-field"><label><?php echo e(t('Sender Name','প্রেরকের নাম')); ?></label><input class="ret-input" name="sender_name" value="<?php echo e($settings['sender_name']??''); ?>"></div>
       <div class="ret-field wide"><label><?php echo e(t('Sender Phone','প্রেরকের ফোন')); ?></label><input class="ret-input" name="sender_phone" value="<?php echo e($settings['sender_phone']??''); ?>"></div>
      <?php else: ?>
       <div class="ret-field wide"><label><?php echo e(t('REDX API Access Token','রেডএক্স API টোকেন')); ?></label><input class="ret-input" name="access_token" type="password" autocomplete="new-password" placeholder="<?php echo e(!empty($settings['access_token'])?t('Saved securely · leave blank to keep','নিরাপদে সংরক্ষিত · আগেরটি রাখতে খালি'):t('Merchant Developer API token','মার্চেন্ট ডেভেলপার API টোকেন')); ?>"></div>
       <div class="ret-field wide"><label><?php echo e(t('Pickup Store ID (not shop ID)','পিকআপ স্টোর আইডি (শপ আইডি নয়)')); ?></label><input class="ret-input" name="pickup_store_id" type="number" min="1" value="<?php echo e($settings['pickup_store_id']??''); ?>"></div>
      <?php endif; ?>
      <div class="ret-field"><label><?php echo e(t('Environment','পরিবেশ')); ?></label><select class="ret-input" name="sandbox"><option value="1" <?php if($sandbox): echo 'selected'; endif; ?>><?php echo e(t('Sandbox / Test','পরীক্ষামূলক')); ?></option><option value="0" <?php if(!$sandbox): echo 'selected'; endif; ?>><?php echo e(t('Live','লাইভ')); ?></option></select></div>
      <div class="ret-field"><label><?php echo e(t('Integration Status','সংযোগ অবস্থা')); ?></label><select class="ret-input" name="is_active"><option value="0" <?php if(!$row?->is_active): echo 'selected'; endif; ?>><?php echo e(t('Disabled','বন্ধ')); ?></option><option value="1" <?php if($row?->is_active): echo 'selected'; endif; ?>><?php echo e(t('Enabled','চালু')); ?></option></select></div>
     </div>
     <?php if($canUpdate): ?><div class="ig-actions"><button type="submit" class="ret-btn"><?php echo e(t('Save settings','সেটিংস সংরক্ষণ')); ?></button></div><?php endif; ?>
    </form>
    <?php if($canUpdate&&$row?->is_active&&$provider!=='sslcommerz'): ?>
     <form method="POST" action="<?php echo e(route('business.admin.settings.integrations.api-keys.test')); ?>" style="margin-top:10px"><?php echo csrf_field(); ?><input type="hidden" name="provider" value="<?php echo e($provider); ?>"><button class="ret-btn alt" type="submit"><?php echo e(t('Test connection','সংযোগ পরীক্ষা করুন')); ?></button></form>
    <?php endif; ?>
    <p class="ig-hint" style="margin-top:12px"><?php echo e($provider==='sslcommerz'?t('Customer payments are confirmed only after server-side validation. Configure your public HTTPS IPN URL in the SSLCommerz merchant panel.','সার্ভার যাচাইয়ের পরই পেমেন্ট নিশ্চিত হবে। SSLCommerz প্যানেলে HTTPS IPN URL দিন।'):($provider==='redx'?t('Use the pickup STORE ID from REDX dashboard; the shop ID is not the same.','রেডএক্সের Pickup Store ID ব্যবহার করুন; Shop ID আলাদা।'):t('Generate merchant API credentials and store ID in Pathao dashboard.','পাঠাও প্যানেল থেকে API credentials ও Store ID নিন।'))); ?></p>
   </section>
  <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
 </div>
</main></div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\retail\integrations\index.blade.php ENDPATH**/ ?>
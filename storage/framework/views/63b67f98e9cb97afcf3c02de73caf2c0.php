<!doctype html>
<html lang="<?php echo e(session('portal_lang','en')); ?>" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
<title><?php echo e($title ?? t('Authority Admin','অথরিটি অ্যাডমিন')); ?> · NexaBiz</title>
<?php echo $__env->make('portals.partials.ui-theme-bootstrap', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('authority.admin.partials.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('authority.admin.partials.sidebar-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('authority.admin.partials.list-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->yieldPushContent('styles'); ?>
<?php echo $__env->make('portals.partials.admin-list-polish', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('portals.partials.admin-interaction-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</head>
<body>
<?php $authorityUser=auth('authority')->user(); ?>
<div class="aa-shell" id="aa-app">
<header class="aa-business-topbar">
    <div style="display:flex;align-items:center;gap:10px;min-width:0">
        <button type="button" class="aa-business-action aa-business-nav-toggle" id="aa-authority-menu-toggle" aria-expanded="false" aria-controls="ws-sidebar-navigation" aria-label="<?php echo e(t('Open navigation','নেভিগেশন খুলুন')); ?>">☰</button>
        <a href="<?php echo e($authorityUser ? app(\App\Services\Authority\Admin\Settings\NavigationManagement\AuthorityNavigation::class)->landing($authorityUser) : route('authority.dashboard')); ?>" class="aa-business-brand"><span class="aa-business-logo">N</span><span class="aa-business-brand-copy"><strong>NexaBiz</strong><small><?php echo e(t('Authority Administration','অথরিটি প্রশাসন')); ?></small></span></a>
    </div>
    <div class="aa-business-actions">
        <?php if($authorityUser && \Illuminate\Support\Facades\Route::has('authority.admin.notifications.inbox.index') && app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class)->can($authorityUser,'platform-settings','notifications','inbox')): ?>
        <a class="aa-business-action" id="aa-notification-inbox" data-count-url="<?php echo e(route('authority.admin.notifications.inbox.count')); ?>" href="<?php echo e(route('authority.admin.notifications.inbox.index')); ?>" aria-label="<?php echo e(t('Notifications','নোটিফিকেশন')); ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span><?php echo e(t('Notifications','নোটিফিকেশন')); ?></span><small id="aa-notification-count" hidden style="background:#b42318;color:white;border-radius:12px;padding:2px 6px;font-size:10px"></small></a>
        <?php endif; ?>
        <button type="button" class="aa-business-action" id="aa-theme" aria-label="<?php echo e(t('Toggle light/dark','থিম পরিবর্তন')); ?>"><span aria-hidden="true">◐</span><span><?php echo e(t('Theme','থিম')); ?></span></button>
        <form method="POST" action="<?php echo e(route('language.set')); ?>"><?php echo csrf_field(); ?><input type="hidden" name="lang" value="<?php echo e(session('portal_lang','en')==='bn'?'en':'bn'); ?>"><button type="submit" class="aa-business-action" aria-label="<?php echo e(t('Change language','ভাষা বদলান')); ?>">◎ <?php echo e(session('portal_lang','en')==='bn'?'English':'বাংলা'); ?></button></form>
        <details class="aa-business-profile aa-user-dropdown"><summary aria-label="<?php echo e(t('Account','অ্যাকাউন্ট')); ?>"><?php echo e(mb_strtoupper(mb_substr($authorityUser?->name??'A',0,1))); ?></summary>
            <div class="aa-business-profile-menu"><strong><?php echo e($authorityUser?->name); ?></strong><small><?php echo e($authorityUser?->email); ?></small><small><?php echo e($authorityUser?->is_super_admin?t('Super Administrator','সুপার অ্যাডমিন'):($authorityUser?->role?->name??t('Staff','স্টাফ'))); ?></small><form method="POST" action="<?php echo e(route('authority.logout')); ?>"><?php echo csrf_field(); ?><button type="submit"><?php echo e(t('Log out','লগআউট')); ?></button></form></div>
        </details>
    </div>
</header>
<div class="aa-workspace">
    <?php echo $__env->make('authority.admin.partials.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div class="ws-sidebar-overlay" id="aa-authority-sidebar-overlay"></div>
    <main class="aa-workspace-main"><div class="aa-content">
        <?php if(session('success')): ?><div class="aa-alert aa-success"><?php echo e(session('success')); ?></div><?php endif; ?>
        <?php if($errors->any()): ?><div class="aa-alert aa-error"><strong><?php echo e(t('Please review:','অনুগ্রহ করে যাচাই করুন:')); ?></strong><ul><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div><?php endif; ?>
        <?php echo $__env->yieldContent('content'); ?>
    </div></main>
</div>
</div>
<?php $aaOldModal=(string)old('_aa_modal',''); ?>
<script>
(()=>{
 const app=document.getElementById('aa-app'),menu=null;
 const inbox=document.getElementById('aa-notification-inbox'),badge=document.getElementById('aa-notification-count');let reading=false;
 async function refreshAuthorityCount(){if(!inbox||!badge||document.hidden||reading)return;reading=true;try{const response=await fetch(inbox.dataset.countUrl,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});if(!response.ok){badge.hidden=true;return;}const data=await response.json();const n=Math.max(0,Math.min(100,Number(data.unread)||0));badge.textContent=n>=100?'99+':String(n);badge.hidden=n===0;}catch(e){badge.hidden=true;}finally{reading=false;}}
 if(inbox){refreshAuthorityCount();setInterval(refreshAuthorityCount,30000);document.addEventListener('visibilitychange',refreshAuthorityCount);}
 document.getElementById('aa-theme')?.addEventListener('click',()=>window.SaasUITheme?.toggle?.());
 document.querySelectorAll('[data-aa-open]').forEach(btn=>btn.addEventListener('click',e=>{e.preventDefault();const dialog=document.getElementById(btn.dataset.aaOpen);if(dialog && !dialog.open){dialog.showModal();window.NexaSearchSelect?.refresh?.(dialog);}}));
 document.querySelectorAll('form[data-aa-confirm]').forEach(form=>form.addEventListener('submit',event=>{if(!window.confirm(form.dataset.aaConfirm))event.preventDefault();}));
 document.querySelectorAll('dialog.aa-modal form').forEach(form=>form.addEventListener('submit',()=>{if(!form.querySelector('[name="_aa_modal"]')){const h=document.createElement('input');h.type='hidden';h.name='_aa_modal';h.value=form.closest('dialog')?.id||'';form.append(h);}}));
 document.querySelectorAll('[data-aa-close]').forEach(btn=>btn.addEventListener('click',()=>btn.closest('dialog')?.close()));
 document.querySelectorAll('dialog.aa-modal').forEach(dialog=>dialog.addEventListener('click',e=>{if(e.target===dialog)dialog.close()}));
 document.querySelectorAll('.aa-user-dropdown').forEach(details=>document.addEventListener('click',e=>{if(details.open && !details.contains(e.target))details.open=false;}));
 const modalOnError=<?php echo \Illuminate\Support\Js::from($aaOldModal)->toHtml() ?>;
 if(modalOnError && document.querySelector('.aa-error')){const dialog=document.getElementById(modalOnError);if(dialog && !dialog.open) dialog.showModal();}
})();
</script>
<?php echo $__env->make('authority.admin.partials.sidebar-script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('authority.admin.partials.list-script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('portals.partials.admin-interaction-script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->yieldPushContent('scripts'); ?>
</body></html>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\authority\admin\layout.blade.php ENDPATH**/ ?>
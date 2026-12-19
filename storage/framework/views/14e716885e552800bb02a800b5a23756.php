<?php
    $authUser = auth('authority')->user();
    $authorityModules = $authUser ? app(\App\Services\Authority\Admin\Settings\NavigationManagement\AuthorityNavigation::class)->forUser($authUser) : collect();
    $currentAuthorityRoute = (string)(request()->route()?->getName() ?? '');
    $authIcons = [
       'businesses'=>'store','business-navigation'=>'boxes','platform-settings'=>'sliders',
       'authorization'=>'shield','audit'=>'history','dashboard'=>'grid'
    ];
?>
<aside class="workspace-sidebar aa-business-sidebar" aria-label="<?php echo e(t('Authority navigation','অথরিটি নেভিগেশন')); ?>" id="ws-sidebar-navigation">
<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" class="ws-sidebar-sprite">
        <symbol id="rs-i-grid" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></symbol>
        <symbol id="rs-i-sliders" viewBox="0 0 24 24"><path d="M4 7h16M4 17h16M9 4v6m6 4v6"/><circle cx="9" cy="7" r="2"/><circle cx="15" cy="17" r="2"/></symbol>
        <symbol id="rs-i-cart" viewBox="0 0 24 24"><path d="M2.5 4h2l2.6 11.5h12.2L22 8H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></symbol>
        <symbol id="rs-i-monitor" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></symbol>
        <symbol id="rs-i-boxes" viewBox="0 0 24 24"><path d="m12 2 9 5-9 5-9-5 9-5Zm-9 5v10l9 5 9-5V7M12 12v10M7.5 4.5l9 5"/></symbol>
        <symbol id="rs-i-truck" viewBox="0 0 24 24"><path d="M3 5h12v12H3zM15 9h4l3 4v4h-7M3 17h2m8 0h4"/><circle cx="8" cy="18" r="2"/><circle cx="19" cy="18" r="2"/></symbol>
        <symbol id="rs-i-wallet" viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="15" rx="2"/><path d="M3 10h18M5 6V4a1 1 0 0 1 1-1h12"/><path d="M16 15h3"/></symbol>
        <symbol id="rs-i-store" viewBox="0 0 24 24"><path d="m3 10 2-6h14l2 6v11H3V10ZM8 21v-7h8v7M3 10c0 2 3 3 4.5 1 1.5 2 4.5 2 6 0 1.5 2 4.5 1 4.5-1"/></symbol>
        <symbol id="rs-i-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 21v-2a6 6 0 0 1 12 0v2M17 6a3 3 0 0 1 0 6m1 4a4 4 0 0 1 3 4v1"/></symbol>
        <symbol id="rs-i-book" viewBox="0 0 24 24"><path d="M12 6c-2-2-6-2-9-1v14c3-1 7-1 9 1 2-2 6-2 9-1V5c-3-1-7-1-9 1ZM12 6v14"/></symbol>
        <symbol id="rs-i-shield" viewBox="0 0 24 24"><path d="m12 2 9 4v6c0 5-3.5 8-9 10-5.5-2-9-5-9-10V6l9-4Z"/><path d="m8 12 3 3 5-6"/></symbol>
        <symbol id="rs-i-chart" viewBox="0 0 24 24"><path d="M4 20V4m0 16h17M8 16v-4m5 4V7m5 9v-6"/></symbol>
        <symbol id="rs-i-history" viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 0 3-6.7M3 4v6h6M12 7v5l3 2"/></symbol>
        <symbol id="rs-i-help" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.6 9a2.5 2.5 0 0 1 4.9.7c0 2-2.5 2.3-2.5 4.3M12 17.5v.2"/></symbol>
        <symbol id="rs-i-folder" viewBox="0 0 24 24"><path d="M3 6a2 2 0 0 1 2-2h5l2 3h7a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z"/></symbol>
        <symbol id="rs-i-chevron" viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></symbol>
        <symbol id="rs-i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16.5 16.5 4.5 4.5"/></symbol>
        <symbol id="rs-i-x" viewBox="0 0 24 24"><path d="M5 5l14 14M19 5 5 19"/></symbol>
        <symbol id="rs-i-logout" viewBox="0 0 24 24"><path d="M9 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4m5-4 4-4-4-4m4 4H9"/></symbol>
    </svg>
<div class="ws-side-top">
    <label class="ws-side-search">
        <svg class="ws-svg" aria-hidden="true"><use href="#rs-i-search"/></svg>
        <input type="search" id="ws-sidebar-search" placeholder="<?php echo e(t('Search menu...','মেনু খুঁজুন...')); ?>" autocomplete="off" aria-label="<?php echo e(t('Search menu','মেনু খুঁজুন')); ?>">
    </label>
</div>
<nav class="ws-side-scroll" aria-label="<?php echo e(t('Authority modules','অথরিটি মডিউল')); ?>">
    <?php $__currentLoopData = $authorityModules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $module): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <?php if($module->slug==='dashboard'): ?>
        <?php $__currentLoopData = $module->menus; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $menu): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php if($menu->route_name && \Illuminate\Support\Facades\Route::has($menu->route_name)): ?>
            <a class="ws-nav-dashboard <?php echo e(request()->routeIs($menu->route_name)?'active':''); ?>" href="<?php echo e(route($menu->route_name)); ?>" <?php if(request()->routeIs($menu->route_name)): ?> aria-current="page" <?php endif; ?>><svg class="ws-svg" aria-hidden="true"><use href="#rs-i-grid"/></svg><span><?php echo e(t('Dashboard','ড্যাশবোর্ড')); ?></span></a>
            <?php endif; ?>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        <?php continue; ?>
    <?php endif; ?>
    <?php
        $selectedModule = $module->menus->contains(function($menu) {
            return ($menu->route_name && request()->routeIs($menu->route_name))
               || $menu->children->contains(fn($child) => $child->route_name && request()->routeIs($child->route_name));
        });
        $icon = $authIcons[$module->slug] ?? 'grid';
    ?>
    <details class="ws-nav-group ws-module" data-ws-module <?php if($selectedModule): ?> open <?php endif; ?>>
        <summary class="ws-module-label <?php echo e($selectedModule?'active':''); ?>">
            <span class="ws-module-icon-wrap"><svg class="ws-svg ws-module-icon" aria-hidden="true"><use href="#rs-i-<?php echo e($icon); ?>"/></svg></span>
            <span class="ws-module-name" title="<?php echo e(t($module->name,$module->name_bn)); ?>"><?php echo e(t($module->name,$module->name_bn)); ?></span>
            <span class="ws-module-count"><?php echo e($module->menus->count()); ?></span>
            <svg class="ws-svg ws-module-chevron" aria-hidden="true"><use href="#rs-i-chevron"/></svg>
        </summary>
        <div class="ws-module-content">
            <?php $__currentLoopData = $module->menus; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $menu): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php if($menu->children->isNotEmpty()): ?>
                <?php $selectedMenu=$menu->children->contains(fn($child)=> $child->route_name && request()->routeIs($child->route_name)); ?>
                <details class="ws-menu" data-ws-menu <?php if($selectedMenu): ?> open <?php endif; ?>>
                    <summary class="<?php echo e($selectedMenu?'active':''); ?>"><svg class="ws-svg" aria-hidden="true"><use href="#rs-i-folder"/></svg><span class="ws-menu-text" title="<?php echo e(t($menu->name,$menu->name_bn)); ?>"><?php echo e(t($menu->name,$menu->name_bn)); ?></span><svg class="ws-svg ws-chevron" aria-hidden="true"><use href="#rs-i-chevron"/></svg></summary>
                    <div class="ws-children">
                    <?php $__currentLoopData = $menu->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $child): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <a class="<?php echo e(request()->routeIs($child->route_name)?'active':''); ?>" href="<?php echo e(route($child->route_name)); ?>" <?php if(request()->routeIs($child->route_name)): ?> aria-current="page" <?php endif; ?>><span><?php echo e(t($child->name,$child->name_bn)); ?></span></a>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </details>
                <?php elseif($menu->route_name && \Illuminate\Support\Facades\Route::has($menu->route_name)): ?>
                <a class="ws-menu-direct <?php echo e(request()->routeIs($menu->route_name)?'active':''); ?>" href="<?php echo e(route($menu->route_name)); ?>" <?php if(request()->routeIs($menu->route_name)): ?> aria-current="page" <?php endif; ?>><svg class="ws-svg" aria-hidden="true"><use href="#rs-i-folder"/></svg><span class="ws-menu-text"><?php echo e(t($menu->name,$menu->name_bn)); ?></span></a>
                <?php endif; ?>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </details>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <?php if($authorityModules->isEmpty()): ?><p class="ws-search-empty"><?php echo e(t('No menu access.','কোনো মেনু অ্যাক্সেস নেই।')); ?></p><?php endif; ?>
    <p class="ws-search-empty" id="ws-search-empty" hidden><?php echo e(t('No matching menus found.','কোনো মেনু পাওয়া যায়নি।')); ?></p>
</nav>
<div class="ws-side-bottom"><div class="ws-side-user">
    <span class="ws-user-avatar"><?php echo e(mb_strtoupper(mb_substr($authUser?->name??'A',0,1))); ?></span>
    <span class="ws-user-text"><strong title="<?php echo e($authUser?->name); ?>"><?php echo e($authUser?->name); ?></strong><small><?php echo e($authUser?->is_super_admin?t('Super Administrator','সুপার অ্যাডমিন'):($authUser?->role?->name??t('Staff','স্টাফ'))); ?></small></span>
    <form method="POST" action="<?php echo e(route('authority.logout')); ?>"><?php echo csrf_field(); ?><button class="ws-signout" type="submit" aria-label="<?php echo e(t('Log out','লগআউট')); ?>" title="<?php echo e(t('Log out','লগআউট')); ?>"><svg class="ws-svg" aria-hidden="true"><use href="#rs-i-logout"/></svg></button></form>
</div></div>
</aside>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\authority\admin\partials\sidebar.blade.php ENDPATH**/ ?>
<?php
    // Sidebar is presentation-only; do not depend on a feature controller's local $modules/$user variables.
    $sideBusiness = request()->attributes->get('current_business');
    $sideUser = \Illuminate\Support\Facades\Auth::guard('business_admin')->user();
    $sideModules = app(\App\Services\Public\Business\Admin\Settings\NavigationManagement\SidebarNavigation::class)->forRequest(request(), $sideUser);
    $sideBusinessKey = (string)(data_get($sideBusiness, 'domain') ?: request()->route('business'));
    $sideName = (string)(data_get($sideBusiness, 'name') ?: t('My Store','আমার দোকান'));
    $sideLogoPath = data_get($sideBusiness, 'logo') ?: data_get($sideBusiness, 'logo_path') ?: data_get($sideBusiness, 'business_logo');
    $sideLogo = $sideLogoPath ? (preg_match('~^https?://~i', $sideLogoPath) ? $sideLogoPath : (str_starts_with($sideLogoPath, '/') ? url($sideLogoPath) : asset(str_starts_with($sideLogoPath, 'storage/') || str_starts_with($sideLogoPath, 'images/') ? $sideLogoPath : 'storage/'.$sideLogoPath))) : null;
    $sideBranch = request()->attributes->get('current_branch');
    $sideWorkspaceLabel = $sideBranch ? navName($sideBranch) : t('Business workspace', 'বিজনেস ওয়ার্কস্পেস');
    $sideUserName = (string)(data_get($sideUser, 'name') ?: t('Administrator', 'অ্যাডমিন'));
    $sideStateKey = 'business-sidebar:v2:'.(int)data_get($sideBusiness, 'id').':'.(int)data_get($sideUser, 'id');
    $sideSearchText = static fn ($item) => trim((string)data_get($item, 'name').' '.(string)data_get($item, 'name_bn'));
    [$sideModule,$sideMenu,$sideChild] = \App\Services\Public\Business\Admin\Settings\NavigationManagement\SidebarNavigation::activeScope(request(), $sideModules);
    $sideModuleIcons = [
        'configurations'=>'sliders', 'sales'=>'cart', 'pos'=>'monitor', 'inventory'=>'boxes',
        'purchase'=>'truck', 'purchasing'=>'truck', 'approval'=>'shield', 'finance'=>'wallet', 'ecommerce'=>'store', 'restaurant'=>'store',
        'pharmacy'=>'boxes', 'education'=>'book', 'laundry'=>'boxes', 'hr'=>'users',
        'assets'=>'boxes', 'support'=>'help', 'authorization'=>'shield', 'settings'=>'sliders',
        'analytics'=>'chart', 'crm'=>'users', 'logistics'=>'truck', 'kitchen'=>'store'
    ];
?>
<?php if($sideBusiness instanceof \App\Models\Business && $sideUser instanceof \App\Models\BusinessUser && (int)$sideUser->business_id === (int)$sideBusiness->id): ?>
<aside id="ws-sidebar-navigation" class="workspace-sidebar bsn-sidebar" aria-label="<?php echo e(t('Business navigation', 'বিজনেস নেভিগেশন')); ?>"
       data-business-sidebar data-sidebar-key="<?php echo e($sideStateKey); ?>" data-sidebar-branch="<?php echo e((int)data_get($sideBranch, 'id')); ?>"
       data-sidebar-open-label="<?php echo e(t('Open navigation', 'নেভিগেশন খুলুন')); ?>"
       data-sidebar-close-label="<?php echo e(t('Close navigation', 'নেভিগেশন বন্ধ করুন')); ?>"
       data-sidebar-collapse-label="<?php echo e(t('Collapse navigation', 'নেভিগেশন ছোট করুন')); ?>"
       data-sidebar-expand-label="<?php echo e(t('Expand navigation', 'নেভিগেশন বড় করুন')); ?>">
    <?php echo $__env->make('public.business.admin.partials.sidebar-icons', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div class="bsn-top">
        <div class="bsn-brand">
            <span class="bsn-brand-avatar" aria-hidden="true">
                <?php if($sideLogo): ?>
                    <img src="<?php echo e($sideLogo); ?>" alt="" width="36" height="36">
                <?php else: ?>
                    <?php echo e(mb_strtoupper(mb_substr($sideName, 0, 1))); ?>

                <?php endif; ?>
            </span>
            <div class="bsn-brand-text">
                <strong title="<?php echo e($sideName); ?>"><?php echo e($sideName); ?></strong>
                <span title="<?php echo e($sideWorkspaceLabel); ?>"><?php echo e($sideWorkspaceLabel); ?></span>
            </div>
            <button type="button" class="bsn-icon-button bsn-collapse" data-sidebar-collapse data-business-sidebar-collapse aria-controls="ws-sidebar-navigation" aria-expanded="true" title="<?php echo e(t('Collapse navigation', 'নেভিগেশন ছোট করুন')); ?>" aria-label="<?php echo e(t('Collapse navigation', 'নেভিগেশন ছোট করুন')); ?>">
                <svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-panel"/></svg>
            </button>
            <button type="button" class="bsn-icon-button bsn-close" data-admin-sidebar-close aria-label="<?php echo e(t('Close navigation', 'নেভিগেশন বন্ধ করুন')); ?>">
                <svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-x"/></svg>
            </button>
        </div>
        <div class="bsn-search-wrap">
            <label class="bsn-search" for="ws-sidebar-search">
                <svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-search"/></svg>
                <input type="search" id="ws-sidebar-search" placeholder="<?php echo e(t('Find a menu', 'মেনু খুঁজুন')); ?>" autocomplete="off" spellcheck="false" aria-label="<?php echo e(t('Search business menus', 'বিজনেস মেনু খুঁজুন')); ?>" aria-controls="bsn-menu-list">
            </label>
            <button type="button" class="bsn-search-clear" data-sidebar-search-clear hidden aria-label="<?php echo e(t('Clear menu search', 'মেনু সার্চ মুছুন')); ?>" title="<?php echo e(t('Clear search', 'সার্চ মুছুন')); ?>"><svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-x"/></svg></button>
            <button type="button" class="bsn-icon-button bsn-search-toggle" data-sidebar-search-toggle aria-label="<?php echo e(t('Search business menus', 'বিজনেস মেনু খুঁজুন')); ?>" title="<?php echo e(t('Search menus', 'মেনু খুঁজুন')); ?>"><svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-search"/></svg></button>
        </div>
    </div>
    <nav class="bsn-scroll" id="bsn-menu-list" aria-label="<?php echo e(t('Business modules', 'ব্যবসার মডিউল')); ?>">
        <a class="bsn-dashboard <?php echo e(request()->routeIs('business.admin.dashboard') ? 'bsn-is-current' : ''); ?>" href="<?php echo e(route('business.admin.dashboard', ['business'=>$sideBusinessKey])); ?>" data-sidebar-link="dashboard" data-sidebar-search="Dashboard ড্যাশবোর্ড" title="<?php echo e(t('Dashboard', 'ড্যাশবোর্ড')); ?>" <?php if(request()->routeIs('business.admin.dashboard')): ?> aria-current="page" <?php endif; ?>>
            <span class="bsn-module-icon"><svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-grid"/></svg></span>
            <span class="bsn-label"><?php echo e(t('Dashboard', 'ড্যাশবোর্ড')); ?></span>
        </a>
        <div class="bsn-section-label"><?php echo e(t('Workspace', 'ওয়ার্কস্পেস')); ?></div>
        <?php $__empty_1 = true; $__currentLoopData = $sideModules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $module): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <?php
                $moduleActive = $sideModule === (string)$module->slug;
                $moduleIcon = $sideModuleIcons[(string)$module->slug] ?? 'grid';
            ?>
            <details class="bsn-module <?php echo e($moduleActive ? 'bsn-is-current' : ''); ?>" data-ws-module data-sidebar-module="<?php echo e($module->slug); ?>" data-sidebar-search="<?php echo e($sideSearchText($module)); ?>" data-sidebar-current="<?php echo e($moduleActive ? 'true' : 'false'); ?>" <?php if($moduleActive): ?> open <?php endif; ?>>
                <summary class="bsn-module-heading" title="<?php echo e(navName($module)); ?>" aria-label="<?php echo e(navName($module)); ?>" aria-controls="bsn-module-<?php echo e($module->id); ?>" aria-expanded="<?php echo e($moduleActive ? 'true' : 'false'); ?>">
                    <span class="bsn-module-icon"><svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-<?php echo e($moduleIcon); ?>"/></svg></span>
                    <span class="bsn-label"><?php echo e(navName($module)); ?></span>
                    <span class="bsn-count" aria-hidden="true"><?php echo e($module->menus->count()); ?></span>
                    <svg class="bsn-icon bsn-chevron" aria-hidden="true"><use href="#rs-i-chevron"/></svg>
                </summary>
                <div class="bsn-module-content" id="bsn-module-<?php echo e($module->id); ?>">
                    <?php $__currentLoopData = $module->menus; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $menu): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php
                            $menuActive = $moduleActive && $sideMenu === (string)$menu->slug;
                            $params = ['business'=>$sideBusinessKey, 'module'=>$module->slug, 'menu'=>$menu->slug];
                        ?>
                        <?php if($menu->children->isNotEmpty()): ?>
                            <details class="bsn-menu <?php echo e($menuActive ? 'bsn-is-current' : ''); ?>" data-ws-menu data-sidebar-menu="<?php echo e($menu->slug); ?>" data-sidebar-search="<?php echo e($sideSearchText($menu)); ?>" data-sidebar-current="<?php echo e($menuActive ? 'true' : 'false'); ?>" <?php if($menuActive): ?> open <?php endif; ?>>
                                <summary class="bsn-menu-heading" title="<?php echo e(navName($menu)); ?>" aria-controls="bsn-children-<?php echo e($menu->id); ?>" aria-expanded="<?php echo e($menuActive ? 'true' : 'false'); ?>">
                                    <span class="bsn-menu-text"><?php echo e(navName($menu)); ?></span>
                                    <svg class="bsn-icon bsn-chevron" aria-hidden="true"><use href="#rs-i-chevron"/></svg>
                                </summary>
                                <div class="bsn-children" id="bsn-children-<?php echo e($menu->id); ?>">
                                    <?php $__currentLoopData = $menu->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $child): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <?php $childActive = $menuActive && $sideChild === (string)$child->slug; ?>
                                        <a class="bsn-child-link <?php echo e($childActive ? 'bsn-is-current' : ''); ?>" href="<?php echo e(route('business.admin.feature', $params+['child'=>$child->slug])); ?>" data-sidebar-child="<?php echo e($child->slug); ?>" data-sidebar-search="<?php echo e($sideSearchText($child)); ?>" title="<?php echo e(navName($child)); ?>" <?php if($childActive): ?> aria-current="page" <?php endif; ?>><span><?php echo e(navName($child)); ?></span></a>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </div>
                            </details>
                        <?php else: ?>
                            <a class="bsn-menu-link <?php echo e($menuActive ? 'bsn-is-current' : ''); ?>" href="<?php echo e(route('business.admin.feature', $params)); ?>" data-sidebar-menu="<?php echo e($menu->slug); ?>" data-sidebar-search="<?php echo e($sideSearchText($menu)); ?>" title="<?php echo e(navName($menu)); ?>" <?php if($menuActive): ?> aria-current="page" <?php endif; ?>><span class="bsn-menu-text"><?php echo e(navName($menu)); ?></span></a>
                        <?php endif; ?>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </details>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <p class="bsn-empty"><?php echo e(t('No menus are available in this workspace. Check your branch, subscription and user permissions.', 'এই ওয়ার্কস্পেসে কোনো মেনু পাওয়া যাচ্ছে না। শাখা, সাবস্ক্রিপশন ও ইউজার পারমিশন যাচাই করুন।')); ?></p>
        <?php endif; ?>
        <p class="bsn-empty bsn-search-empty" id="ws-search-empty" role="status" hidden><?php echo e(t('No matching menus found. Try another name.', 'মেনু পাওয়া যায়নি। অন্য নামে খুঁজুন।')); ?></p>
    </nav>
    <div class="bsn-footer">
        <span class="bsn-user-avatar" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr($sideUserName, 0, 1))); ?></span>
        <div class="bsn-user-text"><strong title="<?php echo e($sideUserName); ?>"><?php echo e($sideUserName); ?></strong><span><?php echo e(t('Business admin', 'বিজনেস অ্যাডমিন')); ?></span></div>
        <form method="POST" action="<?php echo e(route('business.admin.logout', ['business'=>$sideBusinessKey])); ?>" class="bsn-logout-form"><?php echo csrf_field(); ?>
            <button class="bsn-icon-button bsn-logout" type="submit" title="<?php echo e(t('Log out', 'লগআউট')); ?>" aria-label="<?php echo e(t('Log out', 'লগআউট')); ?>"><svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-logout"/></svg></button>
        </form>
    </div>
</aside>
<?php endif; ?>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sidebar.blade.php ENDPATH**/ ?>
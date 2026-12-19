@php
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
@endphp
@if($sideBusiness instanceof \App\Models\Business && $sideUser instanceof \App\Models\BusinessUser && (int)$sideUser->business_id === (int)$sideBusiness->id)
<aside id="ws-sidebar-navigation" class="workspace-sidebar bsn-sidebar" aria-label="{{ t('Business navigation', 'বিজনেস নেভিগেশন') }}"
       data-business-sidebar data-sidebar-key="{{ $sideStateKey }}" data-sidebar-branch="{{ (int)data_get($sideBranch, 'id') }}"
       data-sidebar-open-label="{{ t('Open navigation', 'নেভিগেশন খুলুন') }}"
       data-sidebar-close-label="{{ t('Close navigation', 'নেভিগেশন বন্ধ করুন') }}"
       data-sidebar-collapse-label="{{ t('Collapse navigation', 'নেভিগেশন ছোট করুন') }}"
       data-sidebar-expand-label="{{ t('Expand navigation', 'নেভিগেশন বড় করুন') }}">
    @include('public.business.admin.partials.sidebar-icons')
    <div class="bsn-top">
        <div class="bsn-brand">
            <span class="bsn-brand-avatar" aria-hidden="true">
                @if($sideLogo)
                    <img src="{{ $sideLogo }}" alt="" width="36" height="36">
                @else
                    {{ mb_strtoupper(mb_substr($sideName, 0, 1)) }}
                @endif
            </span>
            <div class="bsn-brand-text">
                <strong title="{{ $sideName }}">{{ $sideName }}</strong>
                <span title="{{ $sideWorkspaceLabel }}">{{ $sideWorkspaceLabel }}</span>
            </div>
            <button type="button" class="bsn-icon-button bsn-collapse" data-sidebar-collapse data-business-sidebar-collapse aria-controls="ws-sidebar-navigation" aria-expanded="true" title="{{ t('Collapse navigation', 'নেভিগেশন ছোট করুন') }}" aria-label="{{ t('Collapse navigation', 'নেভিগেশন ছোট করুন') }}">
                <svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-panel"/></svg>
            </button>
            <button type="button" class="bsn-icon-button bsn-close" data-admin-sidebar-close aria-label="{{ t('Close navigation', 'নেভিগেশন বন্ধ করুন') }}">
                <svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-x"/></svg>
            </button>
        </div>
        <div class="bsn-search-wrap">
            <label class="bsn-search" for="ws-sidebar-search">
                <svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-search"/></svg>
                <input type="search" id="ws-sidebar-search" placeholder="{{ t('Find a menu', 'মেনু খুঁজুন') }}" autocomplete="off" spellcheck="false" aria-label="{{ t('Search business menus', 'বিজনেস মেনু খুঁজুন') }}" aria-controls="bsn-menu-list">
            </label>
            <button type="button" class="bsn-search-clear" data-sidebar-search-clear hidden aria-label="{{ t('Clear menu search', 'মেনু সার্চ মুছুন') }}" title="{{ t('Clear search', 'সার্চ মুছুন') }}"><svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-x"/></svg></button>
            <button type="button" class="bsn-icon-button bsn-search-toggle" data-sidebar-search-toggle aria-label="{{ t('Search business menus', 'বিজনেস মেনু খুঁজুন') }}" title="{{ t('Search menus', 'মেনু খুঁজুন') }}"><svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-search"/></svg></button>
        </div>
    </div>
    <nav class="bsn-scroll" id="bsn-menu-list" aria-label="{{ t('Business modules', 'ব্যবসার মডিউল') }}">
        <a class="bsn-dashboard {{ request()->routeIs('business.admin.dashboard') ? 'bsn-is-current' : '' }}" href="{{ route('business.admin.dashboard', ['business'=>$sideBusinessKey]) }}" data-sidebar-link="dashboard" data-sidebar-search="Dashboard ড্যাশবোর্ড" title="{{ t('Dashboard', 'ড্যাশবোর্ড') }}" @if(request()->routeIs('business.admin.dashboard')) aria-current="page" @endif>
            <span class="bsn-module-icon"><svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-grid"/></svg></span>
            <span class="bsn-label">{{ t('Dashboard', 'ড্যাশবোর্ড') }}</span>
        </a>
        <div class="bsn-section-label">{{ t('Workspace', 'ওয়ার্কস্পেস') }}</div>
        @forelse($sideModules as $module)
            @php
                $moduleActive = $sideModule === (string)$module->slug;
                $moduleIcon = $sideModuleIcons[(string)$module->slug] ?? 'grid';
            @endphp
            <details class="bsn-module {{ $moduleActive ? 'bsn-is-current' : '' }}" data-ws-module data-sidebar-module="{{ $module->slug }}" data-sidebar-search="{{ $sideSearchText($module) }}" data-sidebar-current="{{ $moduleActive ? 'true' : 'false' }}" @if($moduleActive) open @endif>
                <summary class="bsn-module-heading" title="{{ navName($module) }}" aria-label="{{ navName($module) }}" aria-controls="bsn-module-{{ $module->id }}" aria-expanded="{{ $moduleActive ? 'true' : 'false' }}">
                    <span class="bsn-module-icon"><svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-{{ $moduleIcon }}"/></svg></span>
                    <span class="bsn-label">{{ navName($module) }}</span>
                    <span class="bsn-count" aria-hidden="true">{{ $module->menus->count() }}</span>
                    <svg class="bsn-icon bsn-chevron" aria-hidden="true"><use href="#rs-i-chevron"/></svg>
                </summary>
                <div class="bsn-module-content" id="bsn-module-{{ $module->id }}">
                    @foreach($module->menus as $menu)
                        @php
                            $menuActive = $moduleActive && $sideMenu === (string)$menu->slug;
                            $params = ['business'=>$sideBusinessKey, 'module'=>$module->slug, 'menu'=>$menu->slug];
                        @endphp
                        @if($menu->children->isNotEmpty())
                            <details class="bsn-menu {{ $menuActive ? 'bsn-is-current' : '' }}" data-ws-menu data-sidebar-menu="{{ $menu->slug }}" data-sidebar-search="{{ $sideSearchText($menu) }}" data-sidebar-current="{{ $menuActive ? 'true' : 'false' }}" @if($menuActive) open @endif>
                                <summary class="bsn-menu-heading" title="{{ navName($menu) }}" aria-controls="bsn-children-{{ $menu->id }}" aria-expanded="{{ $menuActive ? 'true' : 'false' }}">
                                    <span class="bsn-menu-text">{{ navName($menu) }}</span>
                                    <svg class="bsn-icon bsn-chevron" aria-hidden="true"><use href="#rs-i-chevron"/></svg>
                                </summary>
                                <div class="bsn-children" id="bsn-children-{{ $menu->id }}">
                                    @foreach($menu->children as $child)
                                        @php $childActive = $menuActive && $sideChild === (string)$child->slug; @endphp
                                        <a class="bsn-child-link {{ $childActive ? 'bsn-is-current' : '' }}" href="{{ route('business.admin.feature', $params+['child'=>$child->slug]) }}" data-sidebar-child="{{ $child->slug }}" data-sidebar-search="{{ $sideSearchText($child) }}" title="{{ navName($child) }}" @if($childActive) aria-current="page" @endif><span>{{ navName($child) }}</span></a>
                                    @endforeach
                                </div>
                            </details>
                        @else
                            <a class="bsn-menu-link {{ $menuActive ? 'bsn-is-current' : '' }}" href="{{ route('business.admin.feature', $params) }}" data-sidebar-menu="{{ $menu->slug }}" data-sidebar-search="{{ $sideSearchText($menu) }}" title="{{ navName($menu) }}" @if($menuActive) aria-current="page" @endif><span class="bsn-menu-text">{{ navName($menu) }}</span></a>
                        @endif
                    @endforeach
                </div>
            </details>
        @empty
            <p class="bsn-empty">{{ t('No menus are available in this workspace. Check your branch, subscription and user permissions.', 'এই ওয়ার্কস্পেসে কোনো মেনু পাওয়া যাচ্ছে না। শাখা, সাবস্ক্রিপশন ও ইউজার পারমিশন যাচাই করুন।') }}</p>
        @endforelse
        <p class="bsn-empty bsn-search-empty" id="ws-search-empty" role="status" hidden>{{ t('No matching menus found. Try another name.', 'মেনু পাওয়া যায়নি। অন্য নামে খুঁজুন।') }}</p>
    </nav>
    <div class="bsn-footer">
        <span class="bsn-user-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($sideUserName, 0, 1)) }}</span>
        <div class="bsn-user-text"><strong title="{{ $sideUserName }}">{{ $sideUserName }}</strong><span>{{ t('Business admin', 'বিজনেস অ্যাডমিন') }}</span></div>
        <form method="POST" action="{{ route('business.admin.logout', ['business'=>$sideBusinessKey]) }}" class="bsn-logout-form">@csrf
            <button class="bsn-icon-button bsn-logout" type="submit" title="{{ t('Log out', 'লগআউট') }}" aria-label="{{ t('Log out', 'লগআউট') }}"><svg class="bsn-icon" aria-hidden="true"><use href="#rs-i-logout"/></svg></button>
        </form>
    </div>
</aside>
@endif

<!doctype html>
<html lang="{{ session('portal_lang','en') }}" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ?? t('Authority Admin','অথরিটি অ্যাডমিন') }} · NexaBiz</title>
@include('portals.partials.ui-theme-bootstrap')
@include('authority.admin.partials.styles')
@if(file_exists(public_path('assets/saas-inline-search-select-v4.css')))
<link rel="stylesheet" href="{{ asset('assets/saas-inline-search-select-v4.css') }}?v=20261128">@endif
@stack('styles')
</head>
<body>
@php
    $authorityUser=auth('authority')->user();
    $authorityTree=$authorityUser ? app(\App\Services\Authority\Admin\Settings\NavigationManagement\AuthorityNavigation::class)->forUser($authorityUser) : collect();
@endphp
<div class="aa-layout" id="aa-app">
    <button type="button" class="aa-side-backdrop" id="aa-side-backdrop" aria-label="{{ t('Close navigation','নেভিগেশন বন্ধ করুন') }}"></button>
    <aside class="aa-sidebar" id="aa-sidebar" aria-label="{{ t('Authority navigation','অথরিটি নেভিগেশন') }}">
        <a class="aa-brand" href="{{ route('authority.dashboard') }}">
            <span class="aa-brand-mark"><svg viewBox="0 0 36 36" fill="none" aria-hidden="true"><path d="M8 26V10l20 16V10" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><circle cx="29" cy="7" r="3" fill="#8cc5ff"/></svg></span>
            <span class="aa-brand-copy">NexaBiz<small>{{ t('AUTHORITY CONSOLE','অথরিটি কনসোল') }}</small></span>
            <span class="aa-brand-badge">PRO</span>
        </a>
        <div class="aa-side-scroll">
        <div class="aa-side-caption">{{t('WORKSPACE','ওয়ার্কস্পেস')}}</div>
        @forelse($authorityTree as $module)
        <div class="aa-side-section"><div class="aa-side-title">{{ t($module->name,$module->name_bn) }}</div>
            @foreach($module->menus as $menu)
                @if($menu->children->isNotEmpty())
                @php $navActive = $menu->children->contains(fn($c) => request()->routeIs($c->route_name)); @endphp
                <details class="aa-nav-group" @if($navActive) open @endif>
                    <summary><span class="aa-nav-dot"></span>{{ t($menu->name,$menu->name_bn) }} <span class="aa-chevron">⌄</span></summary>
                    <div class="aa-nav-sub">@foreach($menu->children as $child)
                        <a @class(['active'=>request()->routeIs($child->route_name)]) href="{{ route($child->route_name) }}">{{ t($child->name,$child->name_bn) }}</a>
                    @endforeach</div>
                </details>
                @elseif($menu->route_name && \Illuminate\Support\Facades\Route::has($menu->route_name))
                    <a @class(['aa-nav-link','active'=>request()->routeIs($menu->route_name)]) href="{{ route($menu->route_name) }}"><span class="aa-nav-dot"></span>{{ t($menu->name,$menu->name_bn) }}</a>
                @endif
            @endforeach
        </div>
        @empty<div class="aa-side-title">{{ t('No menu access','কোনো মেনু অনুমতি নেই') }}</div>@endforelse
        </div>
        <div class="aa-side-footer">
            <span class="aa-side-footer-avatar">{{ mb_strtoupper(mb_substr($authorityUser?->name??'A',0,1)) }}</span>
            <span class="aa-side-footer-copy"><strong>{{ $authorityUser?->name }}</strong><small>{{ $authorityUser?->is_super_admin?t('Super Administrator','সুপার অ্যাডমিন'):($authorityUser?->role?->name??t('Staff','স্টাফ')) }}</small></span>
            <span class="aa-side-live" title="{{t('Authenticated','লগইন হয়েছে')}}"></span>
        </div>
    </aside>
    <div class="aa-main-wrap">
        <header class="aa-topbar">
            <div class="aa-top-left"><button type="button" class="aa-icon-btn aa-mobile-menu" id="aa-menu-toggle" aria-label="{{t('Open menu','মেনু খুলুন')}}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
              <span class="aa-top-intro"><span class="aa-top-eyebrow">{{t('NexaBiz / Platform','নেক্সাবিজ / প্ল্যাটফর্ম')}}</span><span class="aa-top-title">{{ t('Authority Administration','অথরিটি অ্যাডমিনিস্ট্রেশন') }}</span></span>
            </div>
            <div class="aa-top-actions">
                <form method="post" action="{{ route('language.set') }}">@csrf<input type="hidden" name="lang" value="{{ session('portal_lang','en')==='bn'?'en':'bn' }}"><button type="submit" class="aa-icon-btn aa-lang">{{ session('portal_lang','en')==='bn'?'EN':'বাংলা' }}</button></form>
                <button type="button" class="aa-icon-btn" id="aa-theme" aria-label="{{ t('Toggle light and dark theme','থিম পরিবর্তন') }}" title="{{t('Change appearance','থিম বদলান')}}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M20.8 15.5A9 9 0 0 1 8.5 3.2 9 9 0 1 0 20.8 15.5Z"/></svg></button>
                <details class="aa-user-dropdown"><summary class="aa-avatar" title="{{ $authorityUser?->name }}" aria-label="{{t('Account menu','অ্যাকাউন্ট মেনু')}}">{{ mb_strtoupper(mb_substr($authorityUser?->name??'A',0,1)) }}</summary>
                    <div class="aa-user-card"><div class="aa-user-card-head"><span class="aa-user-card-avatar">{{mb_strtoupper(mb_substr($authorityUser?->name??'A',0,1))}}</span><span><strong>{{ $authorityUser?->name }}</strong><small>{{ $authorityUser?->email }}</small></span></div><span class="aa-role-chip">{{ $authorityUser?->is_super_admin?t('Super Administrator','সুপার অ্যাডমিন'):($authorityUser?->role?->name??t('Administrator','অ্যাডমিন')) }}</span><form method="post" action="{{ route('authority.logout') }}">@csrf<button type="submit" class="aa-signout">{{ t('Sign out securely','নিরাপদে লগআউট') }}</button></form></div>
                </details>
            </div>
        </header>
        <main class="aa-content">
            @if(session('success'))<div class="aa-alert aa-success">{{ session('success') }}</div>@endif
            @if($errors->any())<div class="aa-alert aa-error"><strong>{{ t('Please review the following:','অনুগ্রহ করে যাচাই করুন:') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            @yield('content')
        </main>
    </div>
</div>
@php $aaOldModal = (string) old('_aa_modal', ''); @endphp
<script>
(()=>{
 const app=document.getElementById('aa-app'),menu=document.getElementById('aa-menu-toggle');
 menu?.addEventListener('click',()=>app.classList.toggle('aa-menu-open'));
 document.getElementById('aa-side-backdrop')?.addEventListener('click',()=>app.classList.remove('aa-menu-open'));
 document.getElementById('aa-theme')?.addEventListener('click',()=>window.SaasUITheme?.toggle?.());
 document.querySelectorAll('[data-aa-open]').forEach(btn=>btn.addEventListener('click',e=>{e.preventDefault();const dialog=document.getElementById(btn.dataset.aaOpen);if(dialog && !dialog.open){dialog.showModal();window.NexaSearchSelect?.refresh?.(dialog);}}));
 document.querySelectorAll('form[data-aa-confirm]').forEach(form=>form.addEventListener('submit',event=>{if(!window.confirm(form.dataset.aaConfirm))event.preventDefault();}));
 document.querySelectorAll('dialog.aa-modal form').forEach(form=>form.addEventListener('submit',()=>{if(!form.querySelector('[name="_aa_modal"]')){const h=document.createElement('input');h.type='hidden';h.name='_aa_modal';h.value=form.closest('dialog')?.id||'';form.append(h);}}));
 document.querySelectorAll('[data-aa-close]').forEach(btn=>btn.addEventListener('click',()=>btn.closest('dialog')?.close()));
 document.querySelectorAll('dialog.aa-modal').forEach(dialog=>dialog.addEventListener('click',e=>{if(e.target===dialog)dialog.close()}));
 document.querySelectorAll('.aa-user-dropdown').forEach(details=>document.addEventListener('click',e=>{if(details.open && !details.contains(e.target))details.open=false;}));
 const modalOnError=@js($aaOldModal);
 if(modalOnError && document.querySelector('.aa-error')){const dialog=document.getElementById(modalOnError);if(dialog && !dialog.open) dialog.showModal();}
})();
</script>
@if(file_exists(public_path('assets/saas-inline-search-select-v4.js')))
<script defer src="{{ asset('assets/saas-inline-search-select-v4.js') }}?v=20261128"></script>@endif
@stack('scripts')
</body></html>

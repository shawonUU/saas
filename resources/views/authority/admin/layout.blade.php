<!doctype html>
<html lang="{{ session('portal_lang','en') }}" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{csrf_token()}}">
<title>{{ $title ?? t('Authority Admin','অথরিটি অ্যাডমিন') }} · NexaBiz</title>
@include('portals.partials.ui-theme-bootstrap')
@include('authority.admin.partials.styles')
@include('authority.admin.partials.sidebar-styles')
@include('authority.admin.partials.list-styles')
@if(file_exists(public_path('assets/saas-inline-search-select-v4.css')))<link rel="stylesheet" href="{{asset('assets/saas-inline-search-select-v4.css')}}?v=20261128">@endif
@stack('styles')
</head>
<body>
@php $authorityUser=auth('authority')->user(); @endphp
<div class="aa-shell" id="aa-app">
<header class="aa-business-topbar">
    <div style="display:flex;align-items:center;gap:10px;min-width:0">
        <button type="button" class="aa-business-action aa-business-nav-toggle" id="aa-authority-menu-toggle" aria-expanded="false" aria-controls="ws-sidebar-navigation" aria-label="{{t('Open navigation','নেভিগেশন খুলুন')}}">☰</button>
        <a href="{{ $authorityUser ? app(\App\Services\Authority\Admin\Settings\NavigationManagement\AuthorityNavigation::class)->landing($authorityUser) : route('authority.dashboard') }}" class="aa-business-brand"><span class="aa-business-logo">N</span><span class="aa-business-brand-copy"><strong>NexaBiz</strong><small>{{t('Authority Administration','অথরিটি প্রশাসন')}}</small></span></a>
    </div>
    <div class="aa-business-actions">
        <button type="button" class="aa-business-action" id="aa-theme" aria-label="{{t('Toggle light/dark','থিম পরিবর্তন')}}"><span aria-hidden="true">◐</span><span>{{t('Theme','থিম')}}</span></button>
        <form method="POST" action="{{route('language.set')}}">@csrf<input type="hidden" name="lang" value="{{session('portal_lang','en')==='bn'?'en':'bn'}}"><button type="submit" class="aa-business-action" aria-label="{{t('Change language','ভাষা বদলান')}}">◎ {{session('portal_lang','en')==='bn'?'English':'বাংলা'}}</button></form>
        <details class="aa-business-profile aa-user-dropdown"><summary aria-label="{{t('Account','অ্যাকাউন্ট')}}">{{mb_strtoupper(mb_substr($authorityUser?->name??'A',0,1))}}</summary>
            <div class="aa-business-profile-menu"><strong>{{$authorityUser?->name}}</strong><small>{{$authorityUser?->email}}</small><small>{{$authorityUser?->is_super_admin?t('Super Administrator','সুপার অ্যাডমিন'):($authorityUser?->role?->name??t('Staff','স্টাফ'))}}</small><form method="POST" action="{{route('authority.logout')}}">@csrf<button type="submit">{{t('Log out','লগআউট')}}</button></form></div>
        </details>
    </div>
</header>
<div class="aa-workspace">
    @include('authority.admin.partials.sidebar')
    <div class="ws-sidebar-overlay" id="aa-authority-sidebar-overlay"></div>
    <main class="aa-workspace-main"><div class="aa-content">
        @if(session('success'))<div class="aa-alert aa-success">{{session('success')}}</div>@endif
        @if($errors->any())<div class="aa-alert aa-error"><strong>{{t('Please review:','অনুগ্রহ করে যাচাই করুন:')}}</strong><ul>@foreach($errors->all() as $error)<li>{{$error}}</li>@endforeach</ul></div>@endif
        @yield('content')
    </div></main>
</div>
</div>
@php $aaOldModal=(string)old('_aa_modal',''); @endphp
<script>
(()=>{
 const app=document.getElementById('aa-app'),menu=null;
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
@include('authority.admin.partials.sidebar-script')
@include('authority.admin.partials.list-script')
@if(file_exists(public_path('assets/saas-inline-search-select-v4.js')))<script defer src="{{asset('assets/saas-inline-search-select-v4.js')}}?v=20261128"></script>@endif
@stack('scripts')
</body></html>

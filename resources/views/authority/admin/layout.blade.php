<!doctype html>
<html lang="{{ session('portal_lang','en') }}" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{csrf_token()}}">
<title>{{ $title ?? t('Authority Admin','অথরিটি অ্যাডমিন') }} · NexaBiz</title>
@include('portals.partials.ui-theme-bootstrap')
@include('authority.admin.partials.styles')
@include('authority.admin.partials.sidebar-styles')
@include('authority.admin.partials.list-styles')
@stack('styles')
@include('portals.partials.admin-list-polish')
@include('portals.partials.admin-interaction-styles')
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
        @if($authorityUser && \Illuminate\Support\Facades\Route::has('authority.admin.notifications.inbox.index') && app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class)->can($authorityUser,'platform-settings','notifications','inbox'))
        <a class="aa-business-action" id="aa-notification-inbox" data-count-url="{{route('authority.admin.notifications.inbox.count')}}" href="{{route('authority.admin.notifications.inbox.index')}}" aria-label="{{t('Notifications','নোটিফিকেশন')}}"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span>{{t('Notifications','নোটিফিকেশন')}}</span><small id="aa-notification-count" hidden style="background:#b42318;color:white;border-radius:12px;padding:2px 6px;font-size:10px"></small></a>
        @endif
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
 const modalOnError=@js($aaOldModal);
 if(modalOnError && document.querySelector('.aa-error')){const dialog=document.getElementById(modalOnError);if(dialog && !dialog.open) dialog.showModal();}
})();
</script>
@include('authority.admin.partials.sidebar-script')
@include('authority.admin.partials.list-script')
@include('portals.partials.admin-interaction-script')
@stack('scripts')
</body></html>

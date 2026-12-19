@extends('authority.admin.layout')
@section('content')
@include('authority.admin.authorization.access-control.partials.workspace-styles')
@php
$canEdit=app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class)->isSuper(auth('authority')->user());
$roleEntries=\App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess::query()->where('role_id',$user->role_id ?? 0)->where('is_active',true)->get()->keyBy(fn($r)=>$r->scope_type.':'.$r->scope_id);
$extraGroups=$extras->groupBy(fn($p)=>str_contains($p->key,'.')?strtok($p->key,'.'):t('General','সাধারণ'));
$actions=['view'=>t('View','দেখা'),'create'=>t('Create','তৈরি'),'update'=>t('Update','পরিবর্তন'),'delete'=>t('Delete','মুছুন')];
@endphp
<div class="aa-page-head"><div><div class="aa-overline">{{t('Authority / Authorization','অথরিটি / অনুমতি')}}</div><h1>{{t('User Access Control','ইউজার অ্যাক্সেস কন্ট্রোল')}}</h1><p>{{t('Module, menu, child menu and extra permissions — same workflow as Business Admin.','মডিউল, মেনু, চাইল্ড মেনু ও অতিরিক্ত পারমিশন—বিজনেস অ্যাডমিনের মতো।')}}</p></div><a class="aa-button secondary" href="{{route('authority.admin.authorization.access-control.index')}}">← {{t('All Users','সব ইউজার')}}</a></div>
<div class="aau-person"><div class="aau-avatar">{{mb_strtoupper(mb_substr($user->name,0,1))}}</div><div><strong>{{$user->name}}</strong><small>{{$user->email}} · {{$user->role?->name ?? t('No role','রোল নেই')}}</small></div><span class="aau-chip">{{t('Role baseline + User override','রোল + ইউজার ওভাররাইড')}}</span></div>
<form method="POST" action="{{route('authority.admin.authorization.access-control.update',$user->id)}}" id="authority-access-form">@csrf @method('PUT')
<div class="aau-toolbar"><div><strong>{{t('Module → Menu → Child Menu','মডিউল → মেনু → চাইল্ড মেনু')}}</strong><p>{{t('Inherit = role; Allow / Deny overrides it. Parent View is required.','Inherit = রোল; Allow / Deny দিয়ে পরিবর্তন করুন। Parent View লাগবে।')}}</p></div><div class="aau-tools"><input type="search" id="aau-search" placeholder="{{t('Search feature or permission…','ফিচার / পারমিশন খুঁজুন…')}}" aria-label="{{t('Search features','ফিচার খুঁজুন')}}"><button type="button" class="aa-button secondary sm" id="aau-expand">{{t('Expand all','সব খুলুন')}}</button><button type="button" class="aa-button secondary sm" id="aau-collapse">{{t('Collapse','বন্ধ করুন')}}</button></div></div>
<div class="aau-legend"><span><i class="aau-key">V</i>{{t('View','দেখা')}}</span><span><i class="aau-key">C</i>{{t('Create','তৈরি')}}</span><span><i class="aau-key">U</i>{{t('Update','পরিবর্তন')}}</span><span><i class="aau-key">D</i>{{t('Delete','মুছুন')}}</span><span class="aau-muted">{{t('Inherited rights are shown as Role: Yes/No.','রোল থেকে পাওয়া অনুমতি পাশে দেখানো আছে।')}}</span></div>
<div class="aau-tree" id="aau-tree">
@foreach($tree as $module)
<details class="aau-module" data-search="{{mb_strtolower(t($module->name,$module->name_bn).' '.$module->slug)}}" @if($loop->first) open @endif><summary><span class="aau-icon">▦</span><strong>{{t($module->name,$module->name_bn)}}</strong><small>{{$module->menus->count()}} {{t('menus','মেনু')}}</small><span class="aau-caret">⌄</span></summary>
<div class="aau-module-content">
@include('authority.admin.authorization.access-control.partials.scope-row',['scopeType'=>'module','entry'=>$module,'entryLabel'=>t($module->name,$module->name_bn),'roleEntries'=>$roleEntries,'grants'=>$grants,'actions'=>$actions])
@foreach($module->menus as $menu)
<details class="aau-menu" data-search="{{mb_strtolower(t($menu->name,$menu->name_bn).' '.$menu->slug)}}" @if($loop->first) open @endif><summary><span class="aau-icon menu">☷</span><strong>{{t($menu->name,$menu->name_bn)}}</strong><small>{{$menu->children->count() ? $menu->children->count().' '.t('children','চাইল্ড') : t('Direct page','সরাসরি পেজ')}}</small><span class="aau-caret">⌄</span></summary><div class="aau-menu-content">
@include('authority.admin.authorization.access-control.partials.scope-row',['scopeType'=>'menu','entry'=>$menu,'entryLabel'=>t($menu->name,$menu->name_bn),'roleEntries'=>$roleEntries,'grants'=>$grants,'actions'=>$actions])
@foreach($menu->children as $child)
<div class="aau-child" data-search="{{mb_strtolower(t($child->name,$child->name_bn).' '.$child->slug)}}">
@include('authority.admin.authorization.access-control.partials.scope-row',['scopeType'=>'child','entry'=>$child,'entryLabel'=>t($child->name,$child->name_bn),'roleEntries'=>$roleEntries,'grants'=>$grants,'actions'=>$actions])
</div>
@endforeach
</div></details>
@endforeach
</div></details>
@endforeach
</div>
<section class="aau-extra"><div class="aau-extra-heading"><span class="aau-icon extra">✧</span><div><h2>{{t('Extra Permissions','অতিরিক্ত পারমিশন')}}</h2><p>{{t('Special actions beyond normal View / Create / Update / Delete.','সাধারণ View/Create/Update/Delete ছাড়াও বিশেষ কার্যক্রম।')}}</p></div></div>
@forelse($extraGroups as $groupName=>$permissions)
<div class="aau-extra-group"><h3>{{ucfirst($groupName)}}</h3><div class="aau-extra-grid">
@foreach($permissions as $permission)
@php $state=array_key_exists($permission->id,$extraGrants) ? ($extraGrants[$permission->id] ? 'allow' : 'deny') : 'inherit'; @endphp
<label class="aau-extra-item"><span><strong>{{t($permission->name,$permission->name_bn)}}</strong><small>{{$permission->key}}</small></span><select class="aau-field" name="extra[{{$permission->id}}]" aria-label="{{t($permission->name,$permission->name_bn)}}" @disabled(!$canEdit)><option value="inherit" @selected($state==='inherit')>{{t('Inherit','রোল অনুসরণ')}}</option><option value="allow" @selected($state==='allow')>{{t('Allow','অনুমতি')}}</option><option value="deny" @selected($state==='deny')>{{t('Deny','নিষেধ')}}</option></select></label>
@endforeach
</div></div>
@empty
<p class="aau-muted">{{ t('No extra permissions are configured.','কোনো অতিরিক্ত পারমিশন সেট করা নেই।') }}</p>
@endforelse
</section>
<div class="aau-sticky"><div><strong>{{t('Permission changes','পারমিশনের পরিবর্তন')}}</strong><small>{{t('User-specific overrides only; role permissions remain unchanged.','শুধু এই ইউজারের override বদলাবে, রোল অপরিবর্তিত।')}}</small></div><div class="aau-tools"><button type="reset" class="aa-button secondary" @disabled(!$canEdit)>{{t('Reset Changes','পরিবর্তন বাতিল')}}</button><button type="submit" class="aa-button" @disabled(!$canEdit)>{{t('Save User Access','ইউজার অ্যাক্সেস সংরক্ষণ')}}</button></div></div>
</form>
@push('scripts')
<script>
(()=>{const root=document.getElementById('aau-tree'),search=document.getElementById('aau-search');if(!root)return;
const nodes=[...root.querySelectorAll('[data-search]')];
search?.addEventListener('input',()=>{const q=search.value.trim().toLocaleLowerCase();nodes.forEach(n=>n.hidden=false);if(!q)return;root.querySelectorAll('.aau-module').forEach(m=>{const matching=[m,...m.querySelectorAll('[data-search]')].some(n=>(n.dataset.search||'').includes(q));m.hidden=!matching;if(matching){m.open=true;m.querySelectorAll('.aau-menu').forEach(n=>{const hit=n.dataset.search.includes(q)||[...n.querySelectorAll('[data-search]')].some(c=>c.dataset.search.includes(q));n.hidden=!hit;if(hit)n.open=true;});}});});
document.getElementById('aau-expand')?.addEventListener('click',()=>root.querySelectorAll('details').forEach(n=>n.open=true));
document.getElementById('aau-collapse')?.addEventListener('click',()=>root.querySelectorAll('details').forEach(n=>n.open=false));
})();
</script>
@endpush
@endsection

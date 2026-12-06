@extends('authority.admin.layout')
@section('content')
@php $aaDefaultPerPage=20; $aaListColumns=[['key'=>'id','type'=>'text'],['key'=>'name','type'=>'text'],['key'=>'hierarchy','type'=>'text'],['key'=>'status','type'=>'bool'],['key'=>'approval_status','type'=>'approval'],['key'=>null,'type'=>null]]; @endphp

@php $aaAccess=app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class); $aaActor=auth('authority')->user(); @endphp
<div class="aa-page-head"><div><div class="aa-overline">{{t('BUSINESS / GLOBAL AUTHORIZATION','বিজনেস / গ্লোবাল অনুমতি')}}</div><h1>{{t('Global Permission Master','গ্লোবাল পারমিশন মাস্টার')}}</h1><p>{{t('One permission catalogue for all businesses; employee assignments remain business-specific.','সব বিজনেসে একটি পারমিশন তালিকা; ইউজার অ্যাক্সেস আলাদা থাকবে।')}}</p></div><div class="aa-actions"><a class="aa-button secondary" href="{{route('authority.features.index')}}">{{t('Business Navigation','বিজনেস নেভিগেশন')}}</a>@if($aaAccess->can($aaActor,'business-navigation','permissions',null,'create'))<button type="button" class="aa-button" data-aa-open="permission-create">+ {{t('Add Permission','পারমিশন যোগ')}}</button>@endif</div></div>
<div class="aa-card aa-list-card">@include('authority.admin.partials.list-toolbar')
<div class="aa-scroll"><table class="aa-table"><thead><tr><th>#</th><th>{{t('Permission','পারমিশন')}}</th><th>{{t('Module / Menu / Child','মডিউল / মেনু / চাইল্ড')}}</th><th>{{t('Status','স্ট্যাটাস')}}</th><th scope="col">{{ t('Approval Status','অনুমোদনের অবস্থা') }}</th><th data-admin-actions>{{t('Actions','অ্যাকশন')}}</th></tr>@include('authority.admin.partials.list-filter-row')</thead><tbody>
@forelse($records as $permission)
<tr><td>{{$permission->id}}</td><td><strong>{{$permission->name}}</strong><small>{{$permission->key}}</small></td><td>{{ $permission->module?->name ?? '—' }} / {{ $permission->menu?->name ?? '—' }} / {{ $permission->childMenu?->name ?? '—' }}</td><td><span @class(['aa-status','positive'=>$permission->is_active,'danger'=>!$permission->is_active])>{{$permission->is_active?t('Active','সক্রিয়'):t('Inactive','নিষ্ক্রিয়')}}</span></td><td>@include('portals.partials.approval-status',['approvalRecord'=>$permission])</td><td><div class="aa-actions">@if($aaAccess->can($aaActor,'business-navigation','permissions',null,'update'))<button type="button" class="aa-button secondary sm" data-aa-open="permission-edit-{{$permission->id}}">{{t('Edit','সম্পাদনা')}}</button>@endif @if($aaAccess->can($aaActor,'business-navigation','permissions',null,'delete'))<form method="post" action="{{route('authority.authorization.permissions.destroy',['record'=>$permission->id])}}" data-aa-confirm="{{t('Delete this global permission?','এই গ্লোবাল পারমিশন মুছবেন?')}}">@csrf @method('DELETE')<button class="aa-button danger sm" type="submit">{{t('Delete','মুছুন')}}</button></form>@endif</div></td></tr>
@empty<tr><td colspan="6">{{t('No permissions found.','কোনো পারমিশন পাওয়া যায়নি।')}}</td></tr>@endforelse
</tbody></table></div>@include('authority.admin.partials.list-pagination',['paginator'=>$records])</div>
@php $permissionTree=$modules->map(fn($m)=>['id'=>$m->id,'menus'=>$m->menus->map(fn($n)=>['id'=>$n->id,'name'=>t($n->name,$n->name_bn),'children'=>$n->children->map(fn($c)=>['id'=>$c->id,'name'=>t($c->name,$c->name_bn)])->values()])->values()])->values(); @endphp
@if($aaAccess->can($aaActor,'business-navigation','permissions',null,'create'))
<dialog class="aa-modal" id="permission-create"><div class="aa-modal-head"><h2>{{t('Create Permission','নতুন পারমিশন')}}</h2><button class="aa-button secondary" type="button" data-aa-close aria-label="{{t('Close','বন্ধ')}}">×</button></div><form method="post" data-gp-form action="{{route('authority.authorization.permissions.store')}}">@csrf<div class="aa-modal-body">@include('authority.admin.authorization.permissions.partials.fields',['permission'=>null])</div><div class="aa-modal-footer"><button type="button" data-aa-close class="aa-button secondary">{{t('Cancel','বাতিল')}}</button><button class="aa-button">{{t('Create Permission','পারমিশন তৈরি')}}</button></div></form></dialog>
@endif
@foreach($records as $permission)
@if($aaAccess->can($aaActor,'business-navigation','permissions',null,'update'))
<dialog class="aa-modal" id="permission-edit-{{$permission->id}}"><div class="aa-modal-head"><h2>{{t('Edit Permission','পারমিশন সম্পাদনা')}}</h2><button class="aa-button secondary" type="button" data-aa-close aria-label="{{t('Close','বন্ধ')}}">×</button></div><form method="post" data-gp-form action="{{route('authority.authorization.permissions.update',['record'=>$permission->id])}}">@csrf @method('PUT')<div class="aa-modal-body">@include('authority.admin.authorization.permissions.partials.fields',['permission'=>$permission])</div><div class="aa-modal-footer"><button type="button" data-aa-close class="aa-button secondary">{{t('Cancel','বাতিল')}}</button><button class="aa-button">{{t('Save Changes','সংরক্ষণ')}}</button></div></form></dialog>
@endif @endforeach
@push('scripts')<script>
(()=>{const tree=@js($permissionTree);
function populate(select,items,selected){select.replaceChildren(new Option('—',''));items.forEach(row=>select.add(new Option(row.name,row.id)));select.value=String(selected||'');select.dispatchEvent(new Event('input',{bubbles:false}));}
document.querySelectorAll('[data-gp-form]').forEach(form=>{
 const mod=form.querySelector('.gp-module'),menu=form.querySelector('.gp-menu'),child=form.querySelector('.gp-child');
 function fillMenus(selectedMenu,selectedChild){const current=tree.find(row=>String(row.id)===mod.value);populate(menu,current?.menus||[],selectedMenu);fillChildren(selectedChild);}
 function fillChildren(selected){const current=tree.find(row=>String(row.id)===mod.value)?.menus.find(row=>String(row.id)===menu.value);populate(child,current?.children||[],selected);}
 mod.addEventListener('change',()=>fillMenus('', ''));menu.addEventListener('change',()=>fillChildren(''));
 fillMenus(menu.dataset.selected,child.dataset.selected);
});})();
</script>@endpush
@endsection

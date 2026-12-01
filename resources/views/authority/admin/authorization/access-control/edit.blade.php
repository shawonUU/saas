@extends('authority.admin.layout')
@section('content')
<div class="aa-page-head"><div><div class="aa-overline">{{t('User Access Control','ইউজার অ্যাক্সেস কন্ট্রোল')}}</div><h1>{{$user->name}}</h1><p>{{$user->email}} · {{$user->role?->name??t('No role','রোল নেই')}}</p></div><a class="aa-button secondary" href="{{route('authority.admin.authorization.access-control.index')}}">{{t('Back','ফিরুন')}}</a></div>
<form method="post" action="{{route('authority.admin.authorization.access-control.update',$user->id)}}">@csrf @method('PUT')
<div class="aa-card"><p class="aa-muted">{{t('Inherit uses the role. Allow or Deny overrides the role at this level; parent View must also be allowed.','Inherit রোল অনুসরণ করে। Allow/Deny ওই স্তরে রোল override করে; parent-এর View অনুমতি থাকতে হবে।')}}</p>
@foreach($tree as $module)<div class="aa-tree-module">
@include('authority.admin.authorization.access-control.partials.override',['type'=>'module','node'=>$module,'label'=>t($module->name,$module->name_bn)])
@foreach($module->menus as $menu)<div class="aa-tree-menu">
@include('authority.admin.authorization.access-control.partials.override',['type'=>'menu','node'=>$menu,'label'=>t($menu->name,$menu->name_bn)])
@foreach($menu->children as $child)<div class="aa-tree-child">
@include('authority.admin.authorization.access-control.partials.override',['type'=>'child','node'=>$child,'label'=>t($child->name,$child->name_bn)])
</div>@endforeach
</div>@endforeach
</div>@endforeach
<h2>{{t('Extra permissions','অতিরিক্ত অনুমতি')}}</h2><div class="aa-grid">@foreach($extras as $permission)<label class="aa-label">{{t($permission->name,$permission->name_bn)}} <small>{{$permission->key}}</small><select class="aa-field" name="extra[{{$permission->id}}]"><option value="inherit">Inherit</option><option value="allow" @selected(array_key_exists($permission->id,$extraGrants) && $extraGrants[$permission->id])>Allow</option><option value="deny" @selected(array_key_exists($permission->id,$extraGrants) && !$extraGrants[$permission->id])>Deny</option></select></label>@endforeach</div>
<div class="aa-toolbar" style="margin-top:18px"><button class="aa-button">{{t('Save Access','অ্যাক্সেস সংরক্ষণ')}}</button></div></div></form>
@endsection
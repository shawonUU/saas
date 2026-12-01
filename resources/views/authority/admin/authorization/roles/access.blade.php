@extends('authority.admin.layout')
@section('content')
<div class="aa-page-head"><div><div class="aa-overline">{{t('Role permissions','রোল পারমিশন')}}</div><h1>{{$role->name}}</h1><p>{{t('Grant actions separately for each Module, Menu and Child Menu. A denied parent blocks its children.','প্রতিটি মডিউল, মেনু ও চাইল্ডে আলাদা অনুমতি। প্যারেন্ট বন্ধ হলে চাইল্ডও বন্ধ।')}}</p></div><a href="{{route('authority.admin.authorization.roles.index')}}" class="aa-button secondary">{{t('Back','ফিরুন')}}</a></div>
<form method="post" action="{{route('authority.admin.authorization.roles.access.save',$role->id)}}">@csrf @method('PUT')
<div class="aa-card">
@foreach($tree as $module)
<div class="aa-tree-module">
@include('authority.admin.authorization.roles.partials.grant',['type'=>'module','node'=>$module,'label'=>t($module->name,$module->name_bn)])
@foreach($module->menus as $menu)<div class="aa-tree-menu">
@include('authority.admin.authorization.roles.partials.grant',['type'=>'menu','node'=>$menu,'label'=>t($menu->name,$menu->name_bn)])
@foreach($menu->children as $child)<div class="aa-tree-child">
@include('authority.admin.authorization.roles.partials.grant',['type'=>'child','node'=>$child,'label'=>t($child->name,$child->name_bn)])
</div>@endforeach
</div>@endforeach
</div>
@endforeach
<h2>{{t('Extra permissions','অতিরিক্ত পারমিশন')}}</h2><div class="aa-grid">@foreach($extras as $permission)<label class="aa-label"><span><input type="checkbox" name="extras[]" value="{{$permission->id}}" @checked(in_array($permission->id,$extraIds))> {{t($permission->name,$permission->name_bn)}}</span><small>{{$permission->key}}</small></label>@endforeach</div>
<div class="aa-toolbar" style="margin-top:20px"><button type="submit" class="aa-button" @disabled($role->is_system)>{{t('Save role permissions','রোল পারমিশন সংরক্ষণ')}}</button></div>
@if($role->is_system)<p class="aa-muted">{{t('System Admin permissions are maintained by the seeder.','সিস্টেম Admin পারমিশন Seeder দ্বারা নির্ধারিত।')}}</p>@endif
</div></form>
@endsection
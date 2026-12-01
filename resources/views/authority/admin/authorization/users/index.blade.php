@extends('authority.admin.layout')
@section('content')
@php $aaDefaultPerPage=15; $aaListColumns=[['key'=>'id','type'=>'text'],['key'=>'user','type'=>'text'],['key'=>'role','type'=>'text'],['key'=>'status','type'=>'bool'],['key'=>null,'type'=>null]]; @endphp

<div class="aa-page-head"><div><div class="aa-overline">{{t('Authorization','অনুমতি')}}</div><h1>{{t('Authority Users','অথরিটি ইউজার')}}</h1><p>{{t('Platform staff accounts and roles.','প্ল্যাটফর্মের স্টাফ অ্যাকাউন্ট ও রোল।')}}</p></div><button class="aa-button" data-aa-open="user-add">+ {{t('Add User','ইউজার যোগ')}}</button></div>
<div class="aa-card aa-list-card">@include('authority.admin.partials.list-toolbar')
<div class="aa-scroll"><table class="aa-table"><thead><tr><th>#</th><th>{{t('User','ইউজার')}}</th><th>{{t('Role','রোল')}}</th><th>{{t('Status','স্ট্যাটাস')}}</th><th>{{t('Actions','অ্যাকশন')}}</th></tr>@include('authority.admin.partials.list-filter-row')</thead><tbody>
@forelse($records as $user)<tr><td>{{$user->id}}</td><td><strong>{{$user->name}}</strong><small>{{$user->email}}</small></td><td>{{$user->role?->name??'—'}} @if($user->is_super_admin)<span class="aa-status">Super Admin</span>@endif</td><td>{{$user->is_active?t('Active','সক্রিয়'):t('Inactive','নিষ্ক্রিয়')}}</td><td><div class="aa-actions">@unless($user->is_super_admin)<a href="{{route('authority.admin.authorization.access-control.show',$user->id)}}" class="aa-button sm">{{t('Access','অ্যাক্সেস')}}</a><button class="aa-button secondary sm" data-aa-open="user-edit-{{$user->id}}">{{t('Edit','সম্পাদনা')}}</button><form method="post" action="{{route('authority.admin.authorization.users.destroy',$user->id)}}" onsubmit="return confirm('Deactivate user?')">@csrf @method('DELETE')<button class="aa-button secondary sm">{{t('Deactivate','নিষ্ক্রিয়')}}</button></form>@endunless</div></td></tr>
@empty<tr><td colspan="5">{{t('No users.','কোনো ইউজার নেই।')}}</td></tr>@endforelse
</tbody></table></div>@include('authority.admin.partials.list-pagination',['paginator'=>$records])</div>
<dialog class="aa-modal" id="user-add"><div class="aa-modal-head"><h2>{{t('Create Authority User','অথরিটি ইউজার তৈরি')}}</h2><button data-aa-close class="aa-button secondary">×</button></div><form method="post" action="{{route('authority.admin.authorization.users.store')}}">@csrf<div class="aa-modal-body aa-grid">
<label class="aa-label">Name<input class="aa-field" name="name" required></label><label class="aa-label">Email<input class="aa-field" type="email" name="email" required></label>
<label class="aa-label">Role<select class="aa-field" name="role_id" required>@foreach($roles as $role)<option value="{{$role->id}}">{{$role->name}}</option>@endforeach</select></label><label class="aa-label">Status<select class="aa-field" name="is_active"><option value="1">Active</option><option value="0">Inactive</option></select></label>
<label class="aa-label">Password<input class="aa-field" type="password" name="password" minlength="10" required></label><label class="aa-label">Confirm password<input class="aa-field" type="password" name="password_confirmation" minlength="10" required></label>
</div><div class="aa-modal-footer"><button class="aa-button">{{t('Create User','ইউজার তৈরি')}}</button></div></form></dialog>
@foreach($records as $user)@unless($user->is_super_admin)
<dialog class="aa-modal" id="user-edit-{{$user->id}}"><div class="aa-modal-head"><h2>{{t('Edit User','ইউজার সম্পাদনা')}}</h2><button data-aa-close class="aa-button secondary">×</button></div><form method="post" action="{{route('authority.admin.authorization.users.update',$user->id)}}">@csrf @method('PUT')<div class="aa-modal-body aa-grid">
<label class="aa-label">Name<input class="aa-field" name="name" value="{{$user->name}}" required></label>
<label class="aa-label">Role<select class="aa-field" name="role_id" required>@foreach($roles as $role)<option value="{{$role->id}}" @selected((int)$user->role_id===(int)$role->id)>{{$role->name}}</option>@endforeach</select></label>
<label class="aa-label">Status<select class="aa-field" name="is_active"><option value="1" @selected($user->is_active)>Active</option><option value="0" @selected(!$user->is_active)>Inactive</option></select></label>
<label class="aa-label">New Password (optional)<input class="aa-field" name="password" type="password" minlength="10"></label><label class="aa-label">Confirm password<input class="aa-field" name="password_confirmation" type="password"></label>
</div><div class="aa-modal-footer"><button class="aa-button">{{t('Save changes','সংরক্ষণ')}}</button></div></form></dialog>
@endunless @endforeach
@endsection

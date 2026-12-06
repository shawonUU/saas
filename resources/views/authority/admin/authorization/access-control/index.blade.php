@extends('authority.admin.layout')
@section('content')
@php $aaDefaultPerPage=20; $aaListColumns=[['key'=>'id','type'=>'text'],['key'=>'user','type'=>'text'],['key'=>'role','type'=>'text'],['key'=>'status','type'=>'bool'],['key'=>'approval_status','type'=>'approval'],['key'=>null,'type'=>null]]; @endphp

<div class="aa-page-head"><div><div class="aa-overline">{{t('Authorization','অনুমতি')}}</div><h1>{{t('User Access Control','ইউজার অ্যাক্সেস কন্ট্রোল')}}</h1><p>{{t('Override role permissions at Module, Menu and Child Menu levels.','মডিউল, মেনু ও চাইল্ড মেনু অনুযায়ী রোল পারমিশন পরিবর্তন করুন।')}}</p></div></div>
<div class="aa-card aa-list-card">@include('authority.admin.partials.list-toolbar')
<div class="aa-scroll"><table class="aa-table"><thead><tr><th>#</th><th>{{t('User','ইউজার')}}</th><th>{{t('Role','রোল')}}</th><th>{{t('Status','স্ট্যাটাস')}}</th><th scope="col">{{ t('Approval Status','অনুমোদনের অবস্থা') }}</th><th data-admin-actions>{{t('Actions','অ্যাকশন')}}</th></tr>@include('authority.admin.partials.list-filter-row')</thead><tbody>
@forelse($users as $user)<tr><td>{{$user->id}}</td><td>{{$user->name}}<small>{{$user->email}}</small></td><td>{{$user->role?->name??'—'}}</td><td>{{$user->is_active?t('Active','সক্রিয়'):t('Inactive','নিষ্ক্রিয়')}}</td><td>@include('portals.partials.approval-status',['approvalRecord'=>$user])</td><td>@unless($user->is_super_admin)<a href="{{route('authority.admin.authorization.access-control.show',$user->id)}}" class="aa-button sm">{{t('Manage Access','অ্যাক্সেস পরিচালনা')}}</a>@else<span class="aa-status">Super Admin</span>@endunless</td></tr>
@empty<tr><td colspan="6">{{t('No users.','কোনো ইউজার নেই।')}}</td></tr>@endforelse
</tbody></table></div>@include('authority.admin.partials.list-pagination',['paginator'=>$users])</div>
@endsection
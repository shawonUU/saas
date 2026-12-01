@extends('authority.admin.layout')
@section('content')
@php $aaDefaultPerPage=15; $aaListColumns=[['key'=>'id','type'=>'text'],['key'=>'name','type'=>'text'],['key'=>'slug','type'=>'text'],['key'=>'status','type'=>'bool'],['key'=>null,'type'=>null]]; @endphp

<div class="aa-page-head"><div><div class="aa-overline">{{t('Authority Navigation','অথরিটি নেভিগেশন')}}</div><h1>{{t('Authority Child Menus','অথরিটি চাইল্ড মেনু')}}</h1><p>{{t('Manage navigation entries without changing Business navigation.','বিজনেস নেভিগেশন না বদলে অথরিটির মেনু পরিচালনা করুন।')}}</p></div><button class="aa-button" data-aa-open="aa-add">+ {{t('Add New','নতুন যোগ করুন')}}</button></div>
<div class="aa-card aa-list-card">@include('authority.admin.partials.list-toolbar')
<div class="aa-scroll"><table class="aa-table"><thead><tr><th>#</th><th>{{t('Name','নাম')}}</th><th>Slug</th><th>{{t('Status','স্ট্যাটাস')}}</th><th>{{t('Actions','অ্যাকশন')}}</th></tr>@include('authority.admin.partials.list-filter-row')</thead><tbody>
@forelse($records as $item)
<tr><td>{{$item->id}}</td><td><strong>{{t($item->name,$item->name_bn)}}</strong></td><td>{{$item->slug}}</td><td><span @class(['aa-status','positive'=>$item->is_active,'danger'=>!$item->is_active])>{{$item->is_active?t('Active','সক্রিয়'):t('Inactive','নিষ্ক্রিয়')}}</span></td><td class="aa-actions"><button type="button" class="aa-button secondary sm" data-aa-open="edit-{{$item->id}}">{{t('Edit','সম্পাদনা')}}</button><form method="post" action="{{route('authority.admin.navigation.child-menus.destroy',$item->id)}}" onsubmit="return confirm('Disable this item?')">@csrf @method('DELETE')<button class="aa-button secondary sm">{{t('Disable','নিষ্ক্রিয়')}}</button></form></td></tr>
@empty<tr><td colspan="5">{{t('No data found.','কোনো তথ্য পাওয়া যায়নি।')}}</td></tr>@endforelse
</tbody></table></div>@include('authority.admin.partials.list-pagination',['paginator'=>$records])</div>
<dialog class="aa-modal" id="aa-add"><div class="aa-modal-head"><h2>{{t('Create','তৈরি করুন')}}</h2><button data-aa-close class="aa-button secondary sm">×</button></div><form method="post" action="{{route('authority.admin.navigation.child-menus.store')}}">@csrf<div class="aa-modal-body">@include('authority.admin.navigation-management.partials.fields',['type'=>'child','item'=>null])</div><div class="aa-modal-footer"><button type="button" data-aa-close class="aa-button secondary">{{t('Cancel','বাতিল')}}</button><button class="aa-button">{{t('Save','সংরক্ষণ')}}</button></div></form></dialog>
@foreach($records as $item)
<dialog class="aa-modal" id="edit-{{$item->id}}"><div class="aa-modal-head"><h2>{{t('Edit','সম্পাদনা')}}</h2><button data-aa-close class="aa-button secondary sm">×</button></div><form method="post" action="{{route('authority.admin.navigation.child-menus.update',$item->id)}}">@csrf @method('PUT')<div class="aa-modal-body">@include('authority.admin.navigation-management.partials.fields',['type'=>'child','item'=>$item])</div><div class="aa-modal-footer"><button type="button" data-aa-close class="aa-button secondary">{{t('Cancel','বাতিল')}}</button><button class="aa-button">{{t('Update','আপডেট')}}</button></div></form></dialog>
@endforeach
@endsection

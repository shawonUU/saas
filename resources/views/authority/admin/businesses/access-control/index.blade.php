@extends('authority.admin.layout')
@section('content')
@php $aaDefaultPerPage=20; $aaListColumns=[['key'=>'id','type'=>'text'],['key'=>'business','type'=>'text'],['key'=>'category','type'=>'text'],['key'=>null,'type'=>null]]; @endphp

<div class="aa-page-head"><div><div class="aa-overline">{{t('Business Access','বিজনেস অ্যাক্সেস')}}</div><h1>{{t('Business Module Overrides','বিজনেস মডিউল ওভাররাইড')}}</h1><p>{{t('Inherit/Enabled/Disabled for each business; category and plan entitlement remain the limit.','প্রতিটি বিজনেসে Inherit/Enabled/Disabled; ক্যাটাগরি ও প্ল্যানের সীমা অপরিবর্তিত।')}}</p></div><a class="aa-button secondary" href="{{route('authority.access.index')}}">{{t('Category Access','ক্যাটাগরি অ্যাক্সেস')}}</a></div>
<div class="aa-card aa-list-card">@include('authority.admin.partials.list-toolbar')<div class="aa-scroll"><table class="aa-table"><thead><tr><th>#</th><th>{{t('Business','বিজনেস')}}</th><th>{{t('Category','ক্যাটাগরি')}}</th><th>{{t('Action','অ্যাকশন')}}</th></tr>@include('authority.admin.partials.list-filter-row')</thead><tbody>
@forelse($records as $business)<tr><td>{{$business->id}}</td><td>{{$business->name}}<small>{{$business->domain}}</small></td><td>{{$business->category?->name??'—'}}</td><td><a href="{{route('authority.access.shop',$business->id)}}" class="aa-button sm">{{t('Manage Module/Menu Access','মডিউল মেনু অ্যাক্সেস')}}</a></td></tr>
@empty<tr><td colspan="4">{{t('No businesses found.','কোনো বিজনেস পাওয়া যায়নি।')}}</td></tr>@endforelse
</tbody></table></div>@include('authority.admin.partials.list-pagination',['paginator'=>$records])</div>
@endsection
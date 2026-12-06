@extends('authority.admin.layout')
@section('content')
@php $aaDefaultPerPage=20; $aaListColumns=[['key'=>'id','type'=>'text'],['key'=>'business','type'=>'text'],['key'=>'category','type'=>'text'],['key'=>'approval','type'=>'approval'],['key'=>'status','type'=>'bool'],['key'=>null,'type'=>null]]; @endphp

<div class="aa-page-head"><div><div class="aa-overline">{{t('Business Management','বিজনেস পরিচালনা')}}</div><h1>{{t('Business Directory','বিজনেস তালিকা')}}</h1><p>{{t('Approve, activate, or suspend businesses.','বিজনেস অনুমোদন, সক্রিয় বা বন্ধ করুন।')}}</p></div></div>
<div class="aa-card aa-list-card">@include('authority.admin.partials.list-toolbar')
<div class="aa-scroll"><table class="aa-table"><thead><tr><th>#</th><th>{{t('Business','বিজনেস')}}</th><th>{{t('Category','ক্যাটাগরি')}}</th><th>{{t('Approval Status','অনুমোদনের অবস্থা')}}</th><th>{{t('Active','সক্রিয়')}}</th><th data-admin-actions>{{t('Actions','অ্যাকশন')}}</th></tr>@include('authority.admin.partials.list-filter-row')</thead><tbody>
@forelse($records as $business)<tr><td>{{$business->id}}</td><td><strong>{{$business->name}}</strong><small>{{$business->domain}}.{{config('saas.domain')}}</small></td><td>{{ $business->category?->name??'—' }}</td><td>@include('portals.partials.approval-status',['approvalRecord'=>$business])</td><td>{{$business->is_active?'Yes':'No'}}</td><td><div class="aa-actions"><button class="aa-button sm" data-aa-open="business-{{$business->id}}">{{t('Manage','পরিচালনা')}}</button><a class="aa-button secondary sm" href="{{route('authority.access.shop',$business->id)}}">{{t('Access','অ্যাক্সেস')}}</a></div></td></tr>
@empty<tr><td colspan="6">{{t('No businesses.','কোনো বিজনেস নেই।')}}</td></tr>@endforelse
</tbody></table></div>@include('authority.admin.partials.list-pagination',['paginator'=>$records])</div>
@foreach($records as $business)<dialog class="aa-modal" id="business-{{$business->id}}"><div class="aa-modal-head"><h2>{{$business->name}}</h2><button data-aa-close class="aa-button secondary">×</button></div><form method="post" action="{{route('authority.admin.businesses.directory.update',$business->id)}}">@csrf @method('PUT')<div class="aa-modal-body aa-grid">
<label class="aa-label">{{t('Approval','অনুমোদন')}}<select class="aa-field" name="approval_status">@foreach(['Approved','Pending','Rejected','Cancelled'] as $s)<option value="{{$s}}" @selected($business->approval_status===$s)>{{$s}}</option>@endforeach</select></label>
<label class="aa-label">{{t('Availability','সক্রিয়তা')}}<select class="aa-field" name="is_active"><option value="1" @selected($business->is_active)>Active</option><option value="0" @selected(!$business->is_active)>Suspended</option></select></label>
</div><div class="aa-modal-footer"><button class="aa-button">{{t('Save Business','সংরক্ষণ')}}</button></div></form></dialog>@endforeach
@endsection

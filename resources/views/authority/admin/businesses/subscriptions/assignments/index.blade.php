@extends('authority.admin.layout')
@section('content')
@php $aaDefaultPerPage=20; $aaListColumns=[['key'=>'id','type'=>'text'],['key'=>'business','type'=>'text'],['key'=>'plan','type'=>'text'],['key'=>'status','type'=>'text'],['key'=>'dates','type'=>'date'],['key'=>'approval_status','type'=>'approval']]; @endphp

<div class="aa-page-head"><div><div class="aa-overline">{{t('Subscriptions','সাবস্ক্রিপশন')}}</div><h1>{{t('Business Subscription Assignments','বিজনেস সাবস্ক্রিপশন বরাদ্দ')}}</h1><p>{{t('Assign a plan from the same category; previous active plans are canceled.','একই ক্যাটাগরির প্ল্যান দিন; আগের সক্রিয় প্ল্যান বন্ধ হবে।')}}</p></div><button class="aa-button" data-aa-open="assignment-add">+ {{t('Assign Plan','প্ল্যান বরাদ্দ')}}</button></div>
<div class="aa-card aa-list-card">@include('authority.admin.partials.list-toolbar')
<div class="aa-scroll"><table class="aa-table"><thead><tr><th>#</th><th>{{t('Business','বিজনেস')}}</th><th>{{t('Plan','প্ল্যান')}}</th><th>{{t('Status','স্ট্যাটাস')}}</th><th>{{t('Start / End','শুরু / শেষ')}}</th><th scope="col">{{ t('Approval Status','অনুমোদনের অবস্থা') }}</th></tr>@include('authority.admin.partials.list-filter-row')</thead><tbody>
@forelse($records as $record)<tr><td>{{$record->id}}</td><td>{{$record->business?->name??'—'}}</td><td>{{$record->plan?->name??'—'}}</td><td>{{$record->subscription_status}}</td><td>{{$record->starts_at?->format('d M Y')}} / {{$record->ends_at?->format('d M Y')??'—'}}</td><td>@include('portals.partials.approval-status',['approvalRecord'=>$record])</td></tr>
@empty<tr><td colspan="6">{{t('No subscriptions.','কোনো সাবস্ক্রিপশন নেই।')}}</td></tr>@endforelse
</tbody></table></div>@include('authority.admin.partials.list-pagination',['paginator'=>$records])</div>
<dialog class="aa-modal" id="assignment-add"><div class="aa-modal-head"><h2>{{t('Assign Subscription','সাবস্ক্রিপশন বরাদ্দ')}}</h2><button data-aa-close class="aa-button secondary">×</button></div><form method="post" action="{{route('authority.admin.businesses.subscriptions.assignments.store')}}">@csrf<div class="aa-modal-body aa-grid">
<label class="aa-label aa-full">{{t('Business','বিজনেস')}}<select class="aa-field" name="business_id" required id="assign-business"><option value="">—</option>@foreach($businesses as $business)<option value="{{$business->id}}" data-category="{{$business->category_id}}">{{$business->name}}</option>@endforeach</select></label>
<label class="aa-label aa-full">{{t('Plan','প্ল্যান')}}<select class="aa-field" name="plan_id" required id="assign-plan"><option value="">—</option>@foreach($plans as $plan)<option value="{{$plan->id}}" data-category="{{$plan->business_category_id}}">{{$plan->name}} — {{$plan->category?->name??''}}</option>@endforeach</select></label>
<label class="aa-label">{{t('End date (optional)','শেষ তারিখ (ঐচ্ছিক)')}}<input class="aa-field" type="date" name="ends_at"></label>
<label class="aa-label aa-full">{{t('Notes','নোট')}}<textarea class="aa-field" name="notes" rows="2"></textarea></label>
</div><div class="aa-modal-footer"><button class="aa-button">{{t('Assign','বরাদ্দ')}}</button></div></form></dialog>
@push('scripts')<script>
(()=>{const business=document.getElementById('assign-business'),plan=document.getElementById('assign-plan');business.addEventListener('change',()=>{const category=business.selectedOptions[0]?.dataset.category;plan.value='';[...plan.options].forEach(o=>{o.hidden=Boolean(o.value)&&o.dataset.category!==category})})})();
</script>@endpush
@endsection
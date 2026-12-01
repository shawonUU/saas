@extends('public.business.admin.layout')
@push('styles')
@include('public.business.admin.configurations._workspace_styles')
@include('public.business.admin.approval._styles')
@endpush
@section('content')
@php $key=request()->route('business');$prefix='business.admin.approval.approval-workflows.'; @endphp
<div class="workspace-layout approval-page">@include('public.business.admin.sidebar')<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ap-head"><div><small>{{t('Approval / Settings','অনুমোদন / সেটিংস')}}</small><h1>{{t('Approval Workflows','অনুমোদন ওয়ার্কফ্লো')}}</h1><p>{{t('Choose a Module or Menu, then set one to three approver steps.','মডিউল/মেনু নির্বাচন করে এক থেকে তিনটি অনুমোদন ধাপ নির্ধারণ করুন।')}}</p></div>@if($permissions['create'])<button type="button" class="ap-btn primary" data-ap-open="ap-create">+ {{t('New Workflow','নতুন ওয়ার্কফ্লো')}}</button>@endif</div>
@if($errors->any())<div class="ap-notice ap-warning" role="alert"><strong>{{t('Please correct the form errors.','ফর্মের ভুলগুলো ঠিক করুন।')}}</strong><ul>@foreach($errors->all() as $error)<li>{{$error}}</li>@endforeach</ul></div>@endif
<div class="ap-notice">{{t('Safe automatic approval currently covers safe Configuration masters and E-commerce Campaign creation only. Stock, POS, payment and accounting posting are blocked from activation until their posting steps are explicitly integrated.','নিরাপদ স্বয়ংক্রিয় অনুমোদন বর্তমানে কনফিগারেশনের মূল তথ্য তৈরিতে কাজ করে। স্টক, POS, পেমেন্ট ও হিসাব পোস্টিংয়ের জন্য আলাদা integration ছাড়া approval চালু করা যাবে না।')}}</div>
<div class="ap-card"><div class="ap-toolbar"><strong style="margin-right:auto">{{t('Configured rules','নির্ধারিত নিয়ম')}}</strong><span class="ap-badge">{{$records->total()}} {{t('workflows','ওয়ার্কফ্লো')}}</span></div><div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>#</th><th>{{t('Name / Scope','নাম / স্কোপ')}}</th><th>{{t('Approver steps','অনুমোদন ধাপ')}}</th><th>{{t('Mode','মোড')}}</th><th>{{t('Actions','অ্যাকশন')}}</th></tr></thead><tbody>
@forelse($records as $entry)<tr data-audit-table="approval_workflows" data-audit-id="{{$entry->id}}"><td>{{$entry->id}}</td><td><strong>{{$entry->name}}</strong><small>{{$entry->scope_key}}</small></td><td>{{$entry->steps->count()}} {{t('step(s)','ধাপ')}}</td><td><span class="ap-badge {{$entry->is_enabled?'approved':'cancelled'}}">{{$entry->is_enabled?t('Active','চালু'):t('Off','বন্ধ')}}</span></td><td>@if($permissions['update'])<button class="ap-btn" type="button" data-ap-open="ap-edit-{{$entry->id}}">{{t('Edit','পরিবর্তন')}}</button>@else — @endif</td></tr>
@empty<tr><td colspan="5">{{t('No workflow configured. All supported new records are Approved by default.','কোনো ওয়ার্কফ্লো নেই। নতুন তথ্য ডিফল্ট Approved হবে।')}}</td></tr>@endforelse
</tbody></table></div><div class="ap-pagination"><span>{{$records->firstItem()??0}}–{{$records->lastItem()??0}} / {{$records->total()}}</span>{{$records->onEachSide(1)->links()}}</div></div>
@php $editing=null; @endphp
@include('public.business.admin.approval.approval-workflows.partials.form-modal',['dialogId'=>'ap-create','entry'=>null,'scopeOptions'=>$scopes,'roleOptions'=>$roles,'postUrl'=>route($prefix.'store',['business'=>$key])])
@foreach($records as $editing)
@include('public.business.admin.approval.approval-workflows.partials.form-modal',['dialogId'=>'ap-edit-'.$editing->id,'entry'=>$editing,'scopeOptions'=>$scopes,'roleOptions'=>$roles,'postUrl'=>route($prefix.'update',['business'=>$key,'record'=>$editing->id])])
@endforeach
</main></div>
@push('scripts')
@php $approvalReopen=old('_form_scope'); @endphp
<script>
(()=>{const reopen=@js($approvalReopen);if(reopen){document.getElementById('ap-'+reopen)?.showModal();}document.querySelectorAll('[data-ap-open]').forEach(b=>b.addEventListener('click',()=>{const d=document.getElementById(b.dataset.apOpen);if(d){d.showModal();window.NexaSearchSelect?.refresh?.(d);}}));document.querySelectorAll('[data-ap-close]').forEach(b=>b.addEventListener('click',()=>b.closest('dialog')?.close()));})();
</script>
@endpush
@endsection

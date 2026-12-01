@extends('public.business.admin.layout')
@push('styles')
@include('public.business.admin.configurations._workspace_styles')
@include('public.business.admin.approval._styles')
@endpush
@section('content')
@php $key=request()->route('business');$prefix='business.admin.approval.approval-workflows.'; @endphp
<div class="workspace-layout approval-page">
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
    <div class="ap-head">
        <div><small>{{ t('Approval / Settings','অনুমোদন / সেটিংস') }}</small><h1>{{ t('Approval Workflows','অনুমোদন ওয়ার্কফ্লো') }}</h1><p>{{ t('Build approval chains with as many named users as needed.','প্রয়োজনমতো ধাপ এবং নির্দিষ্ট ইউজার দিয়ে অনুমোদনের নিয়ম সাজান।') }}</p></div>
        @if($permissions['create'])<button type="button" class="ap-btn primary" data-ap-open="ap-create">+ {{ t('New Workflow','নতুন ওয়ার্কফ্লো') }}</button>@endif
    </div>
    @if($errors->any())<div class="ap-notice ap-warning" role="alert"><strong>{{ t('Please correct the form errors.','ফর্মের ভুলগুলো ঠিক করুন।') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="ap-notice">{{ t('Automatic approval is currently integrated only for safe Configuration masters and E-commerce Campaign creation. Stock, POS, payments and accounting need separate deferred-posting integration.','স্বয়ংক্রিয় অনুমোদন এখন শুধু নিরাপদ Configuration master ও Campaign তৈরিতে যুক্ত। Stock/POS/Payment/Accounts-এর জন্য আলাদা integration প্রয়োজন।') }}</div>
    <div class="ap-card"><div class="ap-toolbar"><strong style="margin-right:auto">{{ t('Configured rules','নির্ধারিত নিয়ম') }}</strong><span class="ap-badge">{{ $records->total() }} {{ t('workflows','ওয়ার্কফ্লো') }}</span></div>
    <div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>#</th><th>{{ t('Name / Scope','নাম / স্কোপ') }}</th><th>{{ t('User-based approval chain','ইউজারভিত্তিক অনুমোদন') }}</th><th>{{ t('Status','স্ট্যাটাস') }}</th><th>{{ t('Actions','অ্যাকশন') }}</th></tr></thead><tbody>
        @forelse($records as $entry)
            <tr data-audit-table="approval_workflows" data-audit-id="{{ $entry->id }}">
                <td>{{ $entry->id }}</td>
                <td><strong>{{ $entry->name }}</strong><small>{{ $entry->scope_key }}</small></td>
                <td>
                    <span class="ap-badge">{{ $entry->steps->count() }} {{ t('steps','ধাপ') }}</span>
                    <small class="ap-chain-summary">@foreach($entry->steps as $step){{ $step->approverUser?->name ?? t('Legacy step','পুরোনো ধাপ') }}@unless($loop->last) → @endunless @endforeach</small>
                    @if($entry->pending_requests_count)<small>{{ $entry->pending_requests_count }} {{ t('requests pending','পেন্ডিং আবেদন') }}</small>@endif
                </td>
                <td><span class="ap-badge {{ $entry->is_enabled ? 'approved' : 'cancelled' }}">{{ $entry->is_enabled ? t('Active','চালু') : t('Off','বন্ধ') }}</span></td>
                <td>@if($permissions['update'])<button class="ap-btn" type="button" data-ap-open="ap-edit-{{ $entry->id }}">{{ t('Edit','পরিবর্তন') }}</button>@else — @endif</td>
            </tr>
        @empty
            <tr><td colspan="5">{{ t('No workflow configured. Without an active rule, new records are Approved by default.','কোনো নিয়ম নেই। সক্রিয় নিয়ম না থাকলে নতুন তথ্য Approved হবে।') }}</td></tr>
        @endforelse
    </tbody></table></div><div class="ap-pagination"><span>{{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} / {{ $records->total() }}</span>{{ $records->onEachSide(1)->links() }}</div></div>
    @include('public.business.admin.approval.approval-workflows.partials.form-modal',['dialogId'=>'ap-create','entry'=>null,'scopeOptions'=>$scopes,'userOptions'=>$users,'postUrl'=>route($prefix.'store',['business'=>$key])])
    @foreach($records as $editing)
        @include('public.business.admin.approval.approval-workflows.partials.form-modal',['dialogId'=>'ap-edit-'.$editing->id,'entry'=>$editing,'scopeOptions'=>$scopes,'userOptions'=>$users,'postUrl'=>route($prefix.'update',['business'=>$key,'record'=>$editing->id])])
    @endforeach
</main>
</div>
@push('scripts')
@php $approvalReopen=old('_form_scope'); @endphp
<script>
(()=>{
    const reopen=@js($approvalReopen);
    const renumber=(dialog)=>{
        const rows=[...dialog.querySelectorAll('[data-ap-step-list] > [data-ap-step-row]')];
        rows.forEach((row,i)=>{
            row.querySelector('[data-ap-step-number]').textContent=i+1;
            row.querySelector('[data-ap-step-up]').disabled=i===0;
            row.querySelector('[data-ap-step-down]').disabled=i===rows.length-1;
            row.querySelector('[data-ap-step-remove]').disabled=rows.length===1;
        });
    };
    document.querySelectorAll('.ap-workflow-dialog').forEach(dialog=>{
        const list=dialog.querySelector('[data-ap-step-list]');
        renumber(dialog);
        dialog.querySelector('[data-ap-add-step]').addEventListener('click',()=>{
            const template=dialog.querySelector('[data-ap-step-template]');
            list.appendChild(template.content.cloneNode(true));
            renumber(dialog);
            window.NexaSearchSelect?.refresh?.(dialog);
            list.lastElementChild?.querySelector('select')?.focus();
        });
        list.addEventListener('click',e=>{
            const button=e.target.closest('[data-ap-step-remove],[data-ap-step-up],[data-ap-step-down]');
            if(!button)return;
            const row=button.closest('[data-ap-step-row]');
            if(button.hasAttribute('data-ap-step-remove') && list.children.length>1)row.remove();
            else if(button.hasAttribute('data-ap-step-up') && row.previousElementSibling)list.insertBefore(row,row.previousElementSibling);
            else if(button.hasAttribute('data-ap-step-down') && row.nextElementSibling)list.insertBefore(row.nextElementSibling,row);
            renumber(dialog);
        });
    });
    document.querySelectorAll('[data-ap-open]').forEach(button=>button.addEventListener('click',()=>{
        const dialog=document.getElementById(button.dataset.apOpen);
        if(dialog){dialog.showModal();window.NexaSearchSelect?.refresh?.(dialog);}
    }));
    document.querySelectorAll('[data-ap-close]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog')?.close()));
    if(reopen){const dialog=document.getElementById('ap-'+reopen);if(dialog){dialog.showModal();window.NexaSearchSelect?.refresh?.(dialog);}}
})();
</script>
@endpush
@endsection

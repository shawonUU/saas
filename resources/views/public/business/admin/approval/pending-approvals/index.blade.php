@extends('public.business.admin.layout')
@push('styles')
@include('public.business.admin.configurations._workspace_styles')
@include('public.business.admin.approval._styles')
@endpush
@section('content')
@php $key=request()->route('business'); @endphp
<div class="workspace-layout approval-page">
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
<div class="ap-head"><div><small>{{ t('Approval / Queue','অনুমোদন / তালিকা') }}</small><h1>{{ t('Pending Approvals','অপেক্ষারত অনুমোদন') }}</h1><p>{{ t('Each step is assigned to one named user, in sequence.','প্রতিটি ধাপ ক্রমানুসারে একজন নির্দিষ্ট ইউজারের দায়িত্বে থাকবে।') }}</p></div><a class="ap-btn" href="{{ route('business.admin.approval.approval-workflows.index',['business'=>$key]) }}">{{ t('Workflows','ওয়ার্কফ্লো') }}</a></div>
@if($errors->any())<div class="ap-notice ap-warning" role="alert"><strong>{{ t('Review could not be saved.','সিদ্ধান্ত সংরক্ষণ হয়নি।') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="ap-card">
<form class="ap-toolbar" method="GET"><span style="margin-right:auto">{{ $records->total() }} {{ t('matching records','রেকর্ড') }}</span><select name="approval_status" class="ap-btn"><option value="Pending" @selected(request('approval_status','Pending')==='Pending')>Pending</option>@foreach(['Approved','Rejected','Cancelled'] as $status)<option value="{{ $status }}" @selected(request('approval_status')===$status)>{{ $status }}</option>@endforeach</select><button class="ap-btn primary" type="submit">{{ t('Filter','ফিল্টার') }}</button><a class="ap-btn" href="{{ route('business.admin.approval.pending-approvals.index',['business'=>$key]) }}">{{ t('Reset','রিসেট') }}</a></form>
<div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>#</th><th>{{ t('Workflow','ওয়ার্কফ্লো') }}</th><th>{{ t('Record','রেকর্ড') }}</th><th>{{ t('Requested by','আবেদনকারী') }}</th><th>{{ t('Step / Assigned to','ধাপ / দায়িত্বপ্রাপ্ত') }}</th><th>{{ t('Status','স্ট্যাটাস') }}</th><th>{{ t('Actions','অ্যাকশন') }}</th></tr></thead><tbody>
@forelse($records as $item)
    @php $action = $actions[$item->id] ?? ['review'=>false,'cancel'=>false,'approver'=>'—']; @endphp
    <tr data-audit-table="approval_requests" data-audit-id="{{ $item->id }}">
        <td>{{ $item->id }}<small>{{ $item->created_at?->format('d M Y H:i') }}</small></td>
        <td><strong>{{ $item->workflow?->name ?? '—' }}</strong></td>
        <td class="ap-record">@if($item->subject_table === 'approval_deferred_actions')
            @php $queued = $deferredActions->get($item->id); @endphp
            <strong>{{ $queued?->route_name ?? t('Deferred action','অপেক্ষমাণ কাজ') }}</strong>
            <small>{{ strtoupper((string)($queued?->action_type ?? 'write')) }} · {{ t('Not posted before final approval','শেষ অনুমোদনের আগে কোনো পোস্টিং নয়') }}</small>
        @else<strong>{{ $item->subject_table }} #{{ $item->subject_id }}</strong>@endif</td>
        <td>{{ $item->requested_by ?: t('System','সিস্টেম') }}</td>
        <td><strong>{{ $item->current_step }} / {{ $item->workflow?->steps?->count() ?? 1 }}</strong><small>{{ $action['approver'] }}</small></td>
        <td><span class="ap-badge {{ strtolower($item->approval_status) }}">{{ $item->approval_status }}</span></td>
        <td>
            @if($action['review'] || $action['cancel'])
                <button type="button" class="ap-btn primary" data-ap-open="ap-decision-{{ $item->id }}">{{ $action['review'] ? t('Review','যাচাই') : t('Cancel Request','আবেদন বাতিল') }}</button>
            @else
                <span class="ap-badge">{{ $item->approval_status === 'Pending' ? t('Waiting for approver','অনুমোদনকারীর অপেক্ষায়') : t('Processed','নিষ্পত্তি') }}</span>
            @endif
        </td>
    </tr>
@empty
    <tr><td colspan="7">{{ t('No matching approval requests.','কোনো আবেদন পাওয়া যায়নি।') }}</td></tr>
@endforelse
</tbody></table></div><div class="ap-pagination"><span>{{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} / {{ $records->total() }}</span>{{ $records->onEachSide(1)->links() }}</div></section>
@foreach($records as $item)
    @php $action = $actions[$item->id] ?? ['review'=>false,'cancel'=>false,'approver'=>'—']; @endphp
    @if($item->approval_status==='Pending' && ($action['review'] || $action['cancel']))
        <dialog class="ap-dialog" id="ap-decision-{{ $item->id }}"><form method="POST" action="{{ route('business.admin.approval.pending-approvals.decision',['business'=>$key,'record'=>$item->id]) }}">
            @csrf <input type="hidden" name="_decision_record" value="{{ $item->id }}">
            <div class="ap-dialog-head"><h2>{{ t('Review approval request','অনুমোদনের আবেদন যাচাই') }} #{{ $item->id }}</h2><button type="button" class="ap-btn" data-ap-close aria-label="{{ t('Close','বন্ধ') }}">✕</button></div>
            <div class="ap-dialog-body">
                <div class="ap-note"><strong>{{ $item->workflow?->name }}</strong> · {{ $item->subject_table === 'approval_deferred_actions' ? ($deferredActions->get($item->id)?->route_name ?? 'Deferred') : $item->subject_table.' #'.$item->subject_id }}<br>{{ t('Step','ধাপ') }} {{ $item->current_step }} / {{ $item->workflow?->steps?->count() ?? 1 }} · {{ $action['approver'] }}</div>
                <label class="ap-field">{{ t('Decision','সিদ্ধান্ত') }}<select name="decision" required>
                    @if($action['review'])<option value="Approved">{{ t('Approve','অনুমোদন') }}</option><option value="Rejected">{{ t('Reject','প্রত্যাখ্যান') }}</option>@endif
                    @if($action['cancel'])<option value="Cancelled">{{ t('Cancel request','আবেদন বাতিল') }}</option>@endif
                </select></label>
                <label class="ap-field">{{ t('Reason / comment','কারণ / মন্তব্য') }}<textarea name="comment" maxlength="2000"></textarea></label>
            </div>
            <div class="ap-dialog-footer"><button type="button" class="ap-btn" data-ap-close>{{ t('Close','বন্ধ') }}</button><button class="ap-btn primary" type="submit">{{ t('Confirm Decision','সিদ্ধান্ত নিশ্চিত করুন') }}</button></div>
        </form></dialog>
    @endif
@endforeach
</main></div>
@php $approvalDecisionReopen=old('_decision_record'); @endphp
@push('scripts')
<script>(()=>{
    const reopen=@js($approvalDecisionReopen);
    if(reopen)document.getElementById('ap-decision-'+reopen)?.showModal();
    document.querySelectorAll('[data-ap-open]').forEach(button=>button.addEventListener('click',()=>document.getElementById(button.dataset.apOpen)?.showModal()));
    document.querySelectorAll('[data-ap-close]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog')?.close()));
})();</script>
@endpush
@endsection

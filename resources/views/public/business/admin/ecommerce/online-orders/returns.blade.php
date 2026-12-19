@extends('public.business.admin.ecommerce.online-orders.shell')
@section('ecommerce_content')
<div class="eo-card"><form class="eo-form" method="get" id="listui-extra-filter" data-listui-filter-row><input type="hidden" name="per_page" value="{{ request('per_page',15) }}"><label>{{ t('Status','অবস্থা') }}<select name="status"><option value="">{{ t('All requests','সব অনুরোধ') }}</option>@foreach(['pending'=>['Pending','অপেক্ষমাণ'],'posted'=>['Processed','সম্পন্ন'],'rejected'=>['Rejected','প্রত্যাখ্যাত']] as $key=>$label)<option value="{{ $key }}" @selected(request('status')===$key)>{{ t(...$label) }}</option>@endforeach</select></label><button class="ret-btn">{{ t('Filter','ফিল্টার') }}</button></form><p class="eo-muted">{{ t('Receive and inspect the goods before approval. Refunds are paid separately after the return is processed.','অনুমোদনের আগে পণ্য গ্রহণ ও পরীক্ষা করুন। রিটার্ন সম্পন্ন হওয়ার পরে টাকা আলাদাভাবে ফেরত দিন।') }}</p></div>
<section class="cfg-panel ui-record-panel">
@include('public.business.admin.shared.list-ui.standalone-toolbar')
<div class="cfg-table-scroll"><table class="cfg-table"><thead><tr><th>{{ t('Request','আবেদন') }}</th><th>{{ t('Order / item','অর্ডার / পণ্য') }}</th><th>{{ t('Quantity','পরিমাণ') }}</th><th>{{ t('Reason','কারণ') }}</th><th>{{ t('Status','অবস্থা') }}</th><th>{{ t('Approval','অনুমোদন') }}</th><th data-admin-actions>{{ t('Actions','অ্যাকশন') }}</th></tr><tr class="cfg-filter-row listui-filter-row" id="listui-colfilters" data-listui-filter-row><th><input type="search" class="cfg-input" form="listui-standard-form" name="f[id]" value="{{ is_scalar(request('f.id'))?request('f.id'):'' }}" placeholder="{{ t('Request ID','আবেদনের আইডি') }}"></th><th><input type="search" class="cfg-input" form="listui-standard-form" name="f[order_id]" value="{{ is_scalar(request('f.order_id'))?request('f.order_id'):'' }}" placeholder="{{ t('Order ID','অর্ডার আইডি') }}"></th><th></th><th><input class="cfg-input" form="listui-standard-form" name="f[reason]" value="{{ is_scalar(request('f.reason'))?request('f.reason'):'' }}" placeholder="{{ t('Reason','কারণ') }}"></th><th></th><th>@include('public.business.admin.shared.list-ui.approval-filter',['filterForm'=>'listui-standard-form'])</th><th><button class="ret-btn" form="listui-standard-form">{{ t('Go','যান') }}</button></th></tr></thead>
<tbody>@forelse($requests as $record)
<tr data-audit-table="ecommerce_return_requests" data-audit-id="{{ $record->id }}"><td>{{ $record->code }}<small class="ui-approval-note">{{ $record->created_at?->format('d M Y') }}</small></td><td><a href="{{ route('business.admin.ecommerce.online-orders.online-order-list.show',['order'=>$record->order_id]) }}">{{ $record->order?->order_no ?: '#'.$record->order_id }}</a><small class="ui-approval-note">{{ $record->item?->name ?: '#'.$record->order_item_id }}</small><small class="ui-approval-note">{{ $record->order?->customer_name }}</small></td><td>{{ $record->quantity+0 }}</td><td>{{ $record->reason }}</td><td>@include('public.business.public.ecommerce.account.status',['status'=>$record->status])@if($record->status==='posted'&&$record->saleReturn)<small class="ui-approval-note">{{ t('Credit','সমন্বয়') }} {{ number_format($record->saleReturn->amount,2) }} · {{ t('Refund paid','রিফান্ড দেওয়া') }} {{ number_format($record->saleReturn->refunded,2) }}</small>@endif</td><td>@include('portals.partials.approval-status',['approvalRecord'=>$record])</td><td>
@if($record->status==='pending'&&$record->sale_return_id)<p class="eo-muted">{{ t('Awaiting approval','অনুমোদনের অপেক্ষায়') }} · #{{ $record->sale_return_id }}</p>
@elseif($record->status==='pending'&&($permissions['update']??false))
<button type="button" class="ret-btn" data-listui-open="return-review-{{ $record->id }}">{{ t('Review / receive','পর্যালোচনা / গ্রহণ') }}</button>
<div class="cfg-modal listui-overlay" id="return-review-{{ $record->id }}" data-listui-modal @if($errors->any()&&old('review_record')==$record->id) data-listui-reopen="1" @endif hidden><div class="cfg-dialog listui-dialog" role="dialog" aria-modal="true" aria-labelledby="return-review-title-{{ $record->id }}" tabindex="-1"><div class="cfg-dialog-header listui-dialog-head"><h2 id="return-review-title-{{ $record->id }}">{{ t('Review return','রিটার্ন পর্যালোচনা') }} · {{ $record->code }}</h2><button class="cfg-dialog-close listui-dialog-close" type="button" data-listui-close aria-label="{{ t('Close','বন্ধ') }}">×</button></div><div class="listui-dialog-body">
@php $restore=(int)old('review_record')===(int)$record->id; @endphp
<form class="eo-request" method="post" data-return-review action="{{ route('business.admin.ecommerce.online-orders.return-requests.review',['record'=>$record->id]) }}">
@csrf<input type="hidden" name="branch_context_id" value="{{ request()->attributes->get('current_branch')?->id }}"><input type="hidden" name="review_record" value="{{ $record->id }}">
<p>{{ $record->item?->name }} · {{ $record->quantity+0 }}</p>
<label>{{ t('Decision','সিদ্ধান্ত') }}<select class="ret-input" name="decision" required><option value="">{{ t('Choose a decision','সিদ্ধান্ত নির্বাচন করুন') }}</option>@if($returnPermissions['create']??false)<option value="posted" @selected($restore&&old('decision')==='posted')>{{ t('Receive and submit return','গ্রহণ করে রিটার্ন জমা দিন') }}</option>@endif<option value="rejected" @selected($restore&&old('decision')==='rejected')>{{ t('Reject request','অনুরোধ প্রত্যাখ্যান') }}</option></select></label>
<label><input type="checkbox" name="received" value="1" @checked($restore&&old('received'))> {{ t('Physical goods received and checked','পণ্য হাতে পেয়েছি ও পরীক্ষা করেছি') }}</label>
<label><input type="hidden" name="restock" value="0"><input type="checkbox" name="restock" value="1" @checked(!$restore||(string)old('restock','1')==='1')> {{ t('Goods are sellable; add them back to stock','পণ্য বিক্রয়যোগ্য; স্টকে যোগ করুন') }}</label>
<p class="eo-muted">{{ t('Leave sellable stock unchecked for damaged or unusable goods. Credit can still be processed.','ক্ষতিগ্রস্ত বা ব্যবহার অযোগ্য পণ্যে স্টকে যোগ দেওয়ার টিক তুলে দিন। টাকা সমন্বয় করা যাবে।') }}</p>
<label>{{ t('Review note','পর্যালোচনা নোট') }}<textarea class="ret-input" name="admin_note" maxlength="255" rows="3">{{ $restore?old('admin_note'):'' }}</textarea></label>
<button class="ret-btn" type="submit">{{ t('Confirm decision','সিদ্ধান্ত নিশ্চিত করুন') }}</button>
</form></div></div></div>
@else<p class="eo-muted">{{ $record->admin_note }}</p>@endif
@if($record->status==='posted'&&$record->sale_return_id&&($returnPermissions['update']??false))<a class="ret-btn alt" href="{{ route('business.admin.sales.returns.index',['return_id'=>$record->sale_return_id]) }}">{{ t('Refund details','রিফান্ডের বিবরণ') }}</a>@endif
</td></tr>
@empty<tr><td colspan="7" class="cfg-empty">{{ t('No return requests.','কোনো রিটার্ন অনুরোধ নেই।') }}</td></tr>@endforelse</tbody></table></div>
@include('public.business.admin.shared.list-ui.pagination',['paginator'=>$requests])
</section>
@include('public.business.admin.shared.list-ui.styles')
@include('public.business.admin.shared.list-ui.scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>document.querySelectorAll('[data-return-review]').forEach(form=>{
    const decision=form.elements.decision,received=form.elements.received,note=form.elements.admin_note;
    const update=()=>{received.required=decision.value==='posted';note.required=decision.value==='rejected';};decision.addEventListener('change',update);update();
    form.addEventListener('submit',event=>{if(form.dataset.submitting==='1'){event.preventDefault();return;}if(!form.checkValidity())return;form.dataset.submitting='1';setTimeout(()=>form.querySelector('button[type="submit"]').disabled=true,0);});
}));
</script>
@endsection

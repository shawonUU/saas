@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.shared.list-ui.styles')
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow">{{ t('Sales','বিক্রয়') }}</div><h1>{{ t('Returns and refunds','রিটার্ন ও রিফান্ড') }}</h1><p>{{ t('Receive returned goods, issue credit and refund collected payments.','ফেরত পণ্য গ্রহণ, টাকা সমন্বয় এবং প্রাপ্ত পেমেন্ট ফেরত দিন।') }}</p></div><div class="ret-actions">@if($permissions['create']??false)<a class="ret-btn" href="{{ route('business.admin.sales.returns.create') }}">+ {{ t('Receive return','রিটার্ন গ্রহণ') }}</a>@endif @if($permissions['update']??false)<button type="button" class="ret-btn alt" data-listui-open="refund-dialog">{{ t('Pay refund','রিফান্ড দিন') }}</button>@endif</div></div>
@if(session('success'))<div class="ret-toast" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ret-error" role="alert">{{ $errors->first() }}</div>@endif

<section class="cfg-panel ui-record-panel">
@include('public.business.admin.shared.list-ui.standalone-toolbar')
@php $headers=['id'=>['Return','রিটার্ন'],'order_id'=>['Order','অর্ডার'],'amount'=>['Credit amount','সমন্বয়ের টাকা'],'refunded'=>['Refund paid','ফেরত দেওয়া টাকা'],'approval_status'=>['Approval','অনুমোদন'],'posting_status'=>['Processing','প্রক্রিয়া'],'reason'=>['Reason','কারণ'],'created_at'=>['Date','তারিখ']]; $postingLabels=['not_posted'=>['Awaiting approval','অনুমোদনের অপেক্ষায়'],'posting'=>['Processing','প্রক্রিয়াধীন'],'posted'=>['Processed','সম্পন্ন'],'failed'=>['Needs review','পর্যালোচনা প্রয়োজন']]; @endphp
<div class="cfg-table-scroll"><table class="cfg-table ret-table"><thead><tr>@foreach($headers as $field=>$label)<th><a href="{{ request()->fullUrlWithQuery(['sort'=>$field,'dir'=>request('sort')===$field&&request('dir')==='asc'?'desc':'asc','page'=>1]) }}">{{ t(...$label) }}</a></th>@endforeach<th data-admin-actions>{{ t('Actions','অ্যাকশন') }}</th></tr>
<tr class="cfg-filter-row listui-filter-row" id="listui-colfilters" data-listui-filter-row>@foreach($headers as $field=>$label)<th>@if($field==='approval_status')@include('public.business.admin.shared.list-ui.approval-filter',['filterForm'=>'listui-standard-form'])@else<input class="cfg-input" form="listui-standard-form" name="f[{{ $field }}]" value="{{ is_scalar(request('f.'.$field))?request('f.'.$field):'' }}" placeholder="{{ t('Filter','ফিল্টার') }}" aria-label="{{ t(...$label) }}">@endif</th>@endforeach<th><button class="ret-btn" form="listui-standard-form">{{ t('Go','যান') }}</button></th></tr></thead>
<tbody>@forelse($records as $record)<tr data-audit-table="returns" data-audit-id="{{ $record->id }}"><td><strong>#{{ $record->id }}</strong></td><td>{{ $record->order?->order_no ?: '#'.$record->order_id }}<small class="ui-approval-note">{{ $record->order?->customer_name }}</small></td><td>{{ number_format($record->amount,2) }}</td><td>{{ number_format($record->refunded,2) }}</td><td>@include('portals.partials.approval-status',['approvalRecord'=>$record])</td><td>{{ $record->posting_status===null?t('Historical','পুরোনো'):t(...($postingLabels[$record->posting_status]??[$record->posting_status,$record->posting_status])) }}</td><td>{{ $record->reason ?: '—' }}</td><td>{{ $record->created_at?->format('d M Y') }}</td><td><div class="cfg-actions"><a class="ret-btn alt" href="{{ route('business.admin.sales.orders.show',['order'=>$record->order_id]) }}">{{ t('Order','অর্ডার') }}</a>@if(($permissions['update']??false)&&$refundOptions->contains('id',$record->id))<button class="ret-btn" type="button" data-listui-open="refund-dialog" data-refund-return="{{ $record->id }}">{{ t('Refund','রিফান্ড') }}</button>@endif</div></td></tr>@empty<tr><td colspan="9" class="cfg-empty">{{ t('No returns found.','কোনো রিটার্ন পাওয়া যায়নি।') }}</td></tr>@endforelse</tbody></table></div>
@include('public.business.admin.shared.list-ui.pagination',['paginator'=>$records])
</section>

@if($permissions['update']??false)
<div class="cfg-modal listui-overlay" id="refund-dialog" data-listui-modal @if($errors->any()) data-listui-reopen="1" @endif hidden>
<div class="cfg-dialog listui-dialog" role="dialog" aria-modal="true" aria-labelledby="refund-dialog-title" tabindex="-1"><div class="cfg-dialog-header listui-dialog-head"><h2 id="refund-dialog-title">{{ t('Pay a refund','টাকা ফেরত দিন') }}</h2><button type="button" class="cfg-dialog-close listui-dialog-close" data-listui-close aria-label="{{ t('Close','বন্ধ') }}">×</button></div><div class="listui-dialog-body">
@if($refundOptions->isEmpty())<p>{{ t('No refund is payable now. Process the return first. Unpaid orders receive credit; refunds are limited to money already collected.','এখন কোনো রিফান্ড প্রদেয় নেই। আগে রিটার্ন সম্পন্ন করুন। অপরিশোধিত অর্ডারে টাকা সমন্বয় হবে; শুধু প্রাপ্ত টাকা ফেরত দেওয়া যায়।') }}</p>@else
<form method="POST" id="refund-form" action="{{ route('business.admin.sales.returns.refund') }}">
@csrf<input type="hidden" name="branch_context_id" value="{{ request()->attributes->get('current_branch')?->id }}"><input type="hidden" name="request_key" value="{{ old('request_key',(string) \Illuminate\Support\Str::uuid()) }}">
<p>{{ t('Refund only the eligible paid amount. Any configured approval is completed before payment is posted.','শুধু প্রযোজ্য প্রাপ্ত টাকা ফেরত দিন। অনুমোদন চালু থাকলে তা শেষ হওয়ার পর পেমেন্ট পোস্ট হবে।') }}</p>
<div class="ret-grid"><div class="ret-field"><label for="refund-return">{{ t('Return and order','রিটার্ন ও অর্ডার') }} *</label><select class="ret-input" name="return_id" id="refund-return" required><option value="">{{ t('Select return','রিটার্ন নির্বাচন করুন') }}</option>@foreach($refundOptions as $option)<option value="{{ $option->id }}" data-max="{{ $option->refundable_now }}" @selected((int)old('return_id',request('return_id'))===(int)$option->id)>#{{ $option->id }} · {{ $option->order->order_no }} · {{ $option->order->customer_name }} · {{ t('Available','প্রদেয়') }} {{ number_format($option->refundable_now,2) }}</option>@endforeach</select></div>
<div class="ret-field"><label for="refund-amount">{{ t('Amount','টাকা') }} *</label><input class="ret-input" id="refund-amount" name="amount" type="number" value="{{ old('amount') }}" required min=".01" step=".01"><small id="refund-limit"></small></div>
<div class="ret-field"><label for="refund-method">{{ t('Payment method','পেমেন্ট পদ্ধতি') }} *</label><select class="ret-input" name="method" id="refund-method"><option value="cash" @selected(old('method')==='cash')>{{ t('Cash','নগদ') }}</option><option value="bank" @selected(old('method')==='bank')>{{ t('Bank','ব্যাংক') }}</option></select></div>
<div class="ret-field"><label for="refund-reference">{{ t('Reference','রেফারেন্স') }}</label><input class="ret-input" id="refund-reference" name="reference_no" maxlength="255" value="{{ old('reference_no') }}"></div></div>
<button class="ret-btn" style="margin-top:16px" type="submit">{{ t('Submit refund','রিফান্ড জমা দিন') }}</button>
</form>
@endif
</div></div></div>
@endif

<div class="ret-card cfg-panel ui-record-panel"><h3>{{ t('Recent refund requests','সাম্প্রতিক রিফান্ড আবেদন') }}</h3><div class="cfg-table-scroll"><table class="cfg-table ret-table"><thead><tr><th>#</th><th>{{ t('Return','রিটার্ন') }}</th><th>{{ t('Amount','টাকা') }}</th><th>{{ t('Method','পদ্ধতি') }}</th><th>{{ t('Approval','অনুমোদন') }}</th><th>{{ t('Processing','প্রক্রিয়া') }}</th></tr></thead><tbody>@forelse($refundRequests as $instruction)<tr data-audit-table="sales_action_requests" data-audit-id="{{ $instruction->id }}"><td>{{ $instruction->id }}</td><td>#{{ $instruction->document_id }}</td><td>{{ number_format($instruction->amount,2) }}</td><td>{{ $instruction->method==='bank'?t('Bank','ব্যাংক'):t('Cash','নগদ') }}</td><td>@include('portals.partials.approval-status',['approvalRecord'=>$instruction])</td><td>{{ t(...($postingLabels[$instruction->posting_status]??[$instruction->posting_status,$instruction->posting_status])) }}</td></tr>@empty<tr><td colspan="6" class="cfg-empty">{{ t('No refund requests.','কোনো রিফান্ড আবেদন নেই।') }}</td></tr>@endforelse</tbody></table></div></div>
</main></div>
@include('public.business.admin.shared.list-ui.scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const form=document.getElementById('refund-form'),select=document.getElementById('refund-return'),amount=document.getElementById('refund-amount'),limit=document.getElementById('refund-limit');
    if(!form)return;
    const update=(fill=false)=>{const max=Number(select.selectedOptions[0]?.dataset.max||0);amount.max=String(max);if(fill||!amount.value)amount.value=max>0?max.toFixed(2):'';limit.textContent=@json(t('Maximum payable','সর্বোচ্চ প্রদেয়'))+': '+max.toFixed(2);};
    select.addEventListener('change',()=>update(true));update();
    document.querySelectorAll('[data-refund-return]').forEach(button=>button.addEventListener('click',()=>{select.value=button.dataset.refundReturn;select.dispatchEvent(new Event('change',{bubbles:true}));}));
    form.addEventListener('submit',event=>{if(form.dataset.submitting==='1'){event.preventDefault();return;}if(!form.checkValidity())return;form.dataset.submitting='1';form.setAttribute('aria-busy','true');setTimeout(()=>form.querySelector('button[type="submit"]').disabled=true,0);});
});
</script>
@endsection

@extends('public.business.admin.layout')
@section('content')
@php
 $qty=static fn($value)=>rtrim(rtrim(number_format((float)$value,3,'.',''),'0'),'.');
 $oldText=static fn($key,$default='')=>is_scalar($value=old($key,$default))?(string)$value:'';
 $stateLabels=['approved'=>t('Ready to receive','গ্রহণের জন্য প্রস্তুত'),'partially_received'=>t('Partially received','আংশিক গ্রহণ'),'received'=>t('Fully received','সম্পূর্ণ গ্রহণ')];
 $stateLabels['partial']=$stateLabels['partially_received'];
@endphp
<div class="ret-page">
 @include('public.business.admin.retail._styles')
 @include('public.business.admin.inventory.po-receive.styles')
 @include('public.business.admin.sidebar')<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
 <main class="workspace-content">
  <div class="ret-title"><div><h1>{{ $po->po_no }}</h1><p>{{ t('Receive purchase order','ক্রয় আদেশের পণ্য গ্রহণ') }}</p></div><a class="ret-btn alt" href="{{ route('business.admin.inventory.po-receive.index') }}">{{ t('All purchase orders','সব ক্রয় আদেশ') }}</a></div>
  @if(session('success'))<div class="ret-toast" role="status">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="ret-error" role="alert">{{ $errors->first() }}</div>@endif
  <section class="ret-card" data-audit-table="purchase_orders" data-audit-id="{{ $po->id }}">
   <div class="po-receive-head"><h2>{{ t('Order summary','আদেশের সারাংশ') }}</h2><span class="po-receive-badge {{ $po->status==='received'?'good':'wait' }}">{{ $stateLabels[$po->status] }}</span></div>
   <div class="po-receive-meta"><div><label>{{ t('Supplier','সরবরাহকারী') }}</label><strong>{{ $supplier?t($supplier->name,$supplier->name_bn):'—' }}</strong></div><div><label>{{ t('Receiving warehouse','গ্রহণের গুদাম') }}</label><strong>{{ $po->warehouse?t($po->warehouse->name,$po->warehouse->name_bn):'—' }}</strong></div><div><label>{{ t('Order value','আদেশের মূল্য') }}</label><strong>{{ number_format((float)$po->total,2) }}</strong></div></div>
   <div class="po-receive-note">{{ t('Enter only the quantity physically received now. The PO rate is fixed. Required approvals finish before inventory and supplier payable are posted.','এখন বাস্তবে পাওয়া পণ্যের পরিমাণ লিখুন। ক্রয় আদেশের মূল্য অপরিবর্তিত থাকবে। প্রয়োজনীয় অনুমোদন শেষ হলে মজুত ও সরবরাহকারীর পাওনা পোস্ট হবে।') }}</div>
  </section>
  <form method="POST" class="ret-card" id="po-receive-form" action="{{ route('business.admin.inventory.po-receive.store',['record'=>$po->id]) }}">
   @csrf<input type="hidden" name="branch_context_id" value="{{ request()->attributes->get('current_branch')?->id }}"><input type="hidden" name="request_key" value="{{ $oldText('request_key',(string)\Illuminate\Support\Str::uuid()) }}">
   <div class="po-receive-head"><h2>{{ t('Receive items','পণ্য গ্রহণ') }}</h2>@if($canReceive)<button class="ret-btn alt" type="button" id="po-fill-available">{{ t('Fill available quantities','উপলব্ধ পরিমাণ পূরণ করুন') }}</button>@endif</div>
   @if(array_sum($pending)>0)<p class="po-receive-note warning">{{ t('Pending quantities belong to receipts awaiting approval. They cannot be received again while those receipts are pending.','অপেক্ষমাণ পরিমাণের রসিদ অনুমোদনের জন্য জমা আছে। সিদ্ধান্ত না হওয়া পর্যন্ত একই পরিমাণ আবার গ্রহণ করা যাবে না।') }}</p>@endif
   <div class="ret-table-wrap" style="margin-top:16px"><table class="ret-table po-receive-items"><thead><tr><th>{{ t('Product','পণ্য') }}</th><th class="po-number">{{ t('Ordered','আদেশ') }}</th><th class="po-number">{{ t('Received','গৃহীত') }}</th><th class="po-number">{{ t('Pending','অপেক্ষমাণ') }}</th><th class="po-number">{{ t('Available','উপলব্ধ') }}</th><th class="po-number">{{ t('Rate','দর') }}</th><th class="po-number">{{ t('Receive now','এখন গ্রহণ') }}</th><th class="po-number">{{ t('Value','মূল্য') }}</th></tr></thead><tbody>
   @foreach($po->items as $line)
    <tr data-po-line><td class="po-item-name"><strong>{{ $line->variant?->product?t($line->variant->product->name,$line->variant->product->name_bn):t('Archived item','আর্কাইভ করা পণ্য') }}</strong><span class="po-receive-help" style="display:block">{{ $line->variant?->sku??'#'.$line->variant_id }}</span></td><td class="po-number">{{ $qty($line->quantity) }}</td><td class="po-number">{{ $qty($line->received_quantity) }}</td><td class="po-number">{{ $qty($pending[$line->id]??0) }}</td><td class="po-number">{{ $qty($available[$line->id]) }}</td><td class="po-number">{{ number_format((float)$line->cost,2) }}</td><td class="po-number"><input type="hidden" name="items[{{ $loop->index }}][id]" value="{{ $line->id }}">@if(!$canReceive||$available[$line->id]<=0)<input type="hidden" name="items[{{ $loop->index }}][quantity]" value="0">@endif<input class="ret-input po-qty-input" type="number" name="items[{{ $loop->index }}][quantity]" value="{{ $oldText('items.'.$loop->index.'.quantity',0) }}" min="0" max="{{ $available[$line->id] }}" step="0.001" data-po-quantity data-rate="{{ $line->cost }}" @disabled(!$canReceive||$available[$line->id]<=0) aria-label="{{ t('Receive quantity for','গ্রহণের পরিমাণ:') }} {{ $line->variant?->sku??$line->variant_id }}"></td><td class="po-number"><output data-po-line-total>0.00</output></td></tr>
   @endforeach
   </tbody></table></div>
   <div class="po-receive-total"><div class="po-receive-summary"><span>{{ t('Receiving quantity','গ্রহণের পরিমাণ') }}: <output id="po-receive-total-quantity">0</output></span><span>{{ t('Receipt value','গ্রহণের মূল্য') }}</span></div><strong><output id="po-receive-total" aria-live="polite">0.00</output></strong></div>
   @if($canReceive)
    <div class="ret-field"><label for="po-receive-note">{{ t('Supplier challan / note (optional)','সরবরাহকারীর চালান / নোট (ঐচ্ছিক)') }}</label><textarea class="ret-input" id="po-receive-note" name="notes" rows="2" maxlength="180">{{ $oldText('notes') }}</textarea></div>
    <div class="po-receive-form-footer"><p class="po-receive-help">{{ t('Accounting: Inventory debit · Supplier payable credit. Supplier payments are recorded from Vendor Payments.','হিসাব: মজুত ডেবিট · সরবরাহকারীর পাওনা ক্রেডিট। Vendor Payments থেকে সরবরাহকারীর পেমেন্ট দেওয়া যাবে।') }}</p><button class="ret-btn" type="submit" id="po-receive-submit">{{ t('Submit receipt','রসিদ জমা দিন') }}</button></div>
   @else
    <p class="po-receive-note">{{ !$permissions['create']?t('You have view access to this order.','এই আদেশটি দেখার অনুমতি আপনার আছে।'):($po->status==='received'?t('All ordered quantities have been received.','আদেশের সব পণ্য গ্রহণ করা হয়েছে।'):t('No quantity is available for another receipt. Review the pending receipts below.','আরেকটি রসিদের জন্য কোনো পরিমাণ উপলব্ধ নেই। নিচে অপেক্ষমাণ রসিদগুলো দেখুন।')) }}</p>
   @endif
  </form>
  <section class="ret-card"><div class="po-receive-head"><h2>{{ t('Receipt history','গ্রহণের ইতিহাস') }}</h2><span class="po-receive-help">{{ $receipts->total() }} {{ t('receipts','টি রসিদ') }}</span></div><div class="ret-table-wrap" style="margin-top:16px"><table class="ret-table"><thead><tr><th>{{ t('Receipt','রসিদ') }}</th><th>{{ t('Quantity','পরিমাণ') }}</th><th>{{ t('Value','মূল্য') }}</th><th>{{ t('Approval','অনুমোদন') }}</th><th>{{ t('Posting','পোস্টিং') }}</th><th>{{ t('Created','তৈরির তারিখ') }}</th></tr></thead><tbody>
   @forelse($receipts as $receipt)<tr data-audit-table="purchases" data-audit-id="{{ $receipt->id }}"><td>{{ $receipt->purchase_no }}@if($receipt->notes)<span class="po-receive-help" style="display:block;white-space:normal;max-width:260px">{{ $receipt->notes }}</span>@endif</td><td>{{ $qty($receipt->items->sum('quantity')) }}</td><td>{{ number_format((float)$receipt->total,2) }}</td><td>@include('portals.partials.approval-status',['approvalRecord'=>$receipt])</td><td>{{ $receipt->posting_status==='posted'?t('Posted','পোস্ট হয়েছে'):t('Not posted','পোস্ট হয়নি') }}</td><td>{{ $receipt->created_at?->format('d M Y, h:i A') }}</td></tr>@empty<tr><td colspan="6" class="po-receive-empty">{{ t('No receipts have been submitted for this PO.','এই ক্রয় আদেশের জন্য কোনো রসিদ জমা হয়নি।') }}</td></tr>@endforelse
   </tbody></table></div>@include('public.business.admin.shared.list-ui.pagination',['paginator'=>$receipts])</section>
 </main>
</div>
<script>
(()=>{
 const form=document.getElementById('po-receive-form');
 const lines=[...form.querySelectorAll('[data-po-line]')];
 const button=document.getElementById('po-receive-submit');
 const fixed=value=>Number(value).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
 function update(){let quantity=0,cents=0;lines.forEach(line=>{const input=line.querySelector('[data-po-quantity]');const units=input.disabled?0:Math.max(0,Math.round((Number(input.value)||0)*1000));const rate=Math.max(0,Math.round((Number(input.dataset.rate)||0)*100));const amount=Math.trunc(units/1000)*rate+Math.floor(((units%1000)*rate+500)/1000);quantity+=units;cents+=amount;line.querySelector('[data-po-line-total]').textContent=fixed(amount/100);});document.getElementById('po-receive-total-quantity').textContent=quantity/1000;document.getElementById('po-receive-total').textContent=fixed(cents/100);if(button&&!form.dataset.submitting)button.disabled=quantity<=0;}
 form.addEventListener('input',update);
 document.getElementById('po-fill-available')?.addEventListener('click',()=>{lines.forEach(line=>{const input=line.querySelector('[data-po-quantity]');if(!input.disabled)input.value=input.max;});update();});
 form.addEventListener('submit',event=>{if(event.defaultPrevented)return;if(form.dataset.submitting){event.preventDefault();return;}if(!form.checkValidity())return;form.dataset.submitting='1';if(button){button.disabled=true;button.setAttribute('aria-busy','true');}});
 update();
})();
</script>
@endsection

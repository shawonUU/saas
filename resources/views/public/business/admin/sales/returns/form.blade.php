@extends('public.business.admin.layout')
@section('content')
<style>#return-receipt-label[hidden]{display:none!important}</style>
<div class="ret-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><h1>{{ t('Receive a sales return','বিক্রয় রিটার্ন গ্রহণ') }}</h1><p>{{ t('Receive items, issue credit, then refund any eligible paid amount.','পণ্য গ্রহণ করুন, টাকা সমন্বয় করুন এবং প্রযোজ্য পরিশোধিত টাকা ফেরত দিন।') }}</p></div><a class="ret-btn alt" href="{{ route('business.admin.sales.returns.index') }}">{{ t('Returns and refunds','রিটার্ন ও রিফান্ড') }}</a></div>
@if($errors->any())<div class="ret-error" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
@if($orders->isEmpty())<div class="ret-card"><h2>{{ t('No eligible orders','রিটার্নযোগ্য অর্ডার নেই') }}</h2><p>{{ t('A delivery order becomes eligible after delivery or when an undelivered parcel has returned to the store. Open an older eligible order from All Orders to start its return.','ডেলিভারি সম্পন্ন হলে বা পার্সেল স্টোরে ফেরত এলে ডেলিভারি অর্ডারের রিটার্ন করা যায়। পুরোনো রিটার্নযোগ্য অর্ডার All Orders থেকে খুলে রিটার্ন শুরু করুন।') }}</p><a class="ret-btn alt" href="{{ route('business.admin.sales.orders.index') }}">{{ t('All orders','সব অর্ডার') }}</a></div>@else
<form method="POST" class="ret-card" id="sales-return-form" action="{{ route('business.admin.sales.returns.store') }}">
@csrf<input type="hidden" name="branch_context_id" value="{{ request()->attributes->get('current_branch')?->id }}"><input type="hidden" name="request_key" value="{{ old('request_key',(string) \Illuminate\Support\Str::uuid()) }}">
<div class="ret-grid">
    <div class="ret-field"><label for="ret-return-order">{{ t('Sales order','বিক্রয় অর্ডার') }} *</label><select name="order_id" id="ret-return-order" required class="ret-input"><option value="">{{ t('Select order','অর্ডার নির্বাচন করুন') }}</option>@foreach($orders as $order)<option value="{{ $order->id }}" @selected((int)$selectedOrder===(int)$order->id)>{{ $order->order_no }} · {{ $order->customer_name ?: t('Walk-in customer','সাধারণ ক্রেতা') }} · {{ number_format($order->total,2) }}</option>@endforeach</select></div>
    <div class="ret-field"><label for="return-reason">{{ t('Reason','কারণ') }}</label><input id="return-reason" class="ret-input" name="reason" value="{{ old('reason') }}" maxlength="255" placeholder="{{ t('Why are these items being returned?','পণ্য ফেরতের কারণ লিখুন') }}"></div>
</div>
<p style="margin-top:12px">{{ t('Only enter quantities being received now. Pending requests are excluded from the available quantity.','এখন যে পরিমাণ গ্রহণ করছেন শুধু সেটি লিখুন। অপেক্ষমাণ আবেদনের পরিমাণ অবশিষ্ট থেকে বাদ দেওয়া আছে।') }}</p>
<div class="ret-field"><label for="ret-return-scan">{{ t('Scan barcode / SKU','বারকোড / SKU স্ক্যান করুন') }}</label><input id="ret-return-scan" class="ret-input" type="search" autocomplete="off"><small id="ret-return-status" role="status" aria-live="polite"></small></div>
<div style="overflow-x:auto;margin:16px 0"><table class="ret-table" style="min-width:580px;width:100%"><thead><tr><th>{{ t('Product','পণ্য') }}</th><th>{{ t('Available','অবশিষ্ট') }}</th><th>{{ t('Receive quantity','গ্রহণের পরিমাণ') }}</th><th>{{ t('Return to sellable stock','বিক্রয়যোগ্য স্টকে যোগ') }}</th></tr></thead><tbody id="ret-return-items"></tbody></table></div>
<p><small>{{ t('Uncheck sellable stock for damaged or unusable goods. Customer credit is unchanged; those goods are not added to available stock. Delivery charges are not refunded by this return.','ক্ষতিগ্রস্ত বা ব্যবহার অযোগ্য পণ্যে স্টকে যোগ দেওয়ার টিক তুলে দিন। গ্রাহকের সমন্বয়ের টাকা একই থাকবে; পণ্য বিক্রয়যোগ্য স্টকে যোগ হবে না। এই রিটার্নে ডেলিভারি চার্জ ফেরত হয় না।') }}</small></p>
<label id="return-receipt-label" style="display:flex;align-items:center;gap:9px;margin:18px 0" hidden><input type="checkbox" name="received" id="return-received" value="1" @checked(old('received'))> {{ t('I have physically received the selected returned goods.','নির্বাচিত ফেরত পণ্য আমি হাতে পেয়েছি।') }}</label>
<button class="ret-btn" type="submit" id="return-submit">{{ t('Receive and submit return','গ্রহণ ও রিটার্ন জমা দিন') }}</button>
</form>
@php
$orderData=$orders->mapWithKeys(fn($o)=>[$o->id=>[
    'delivery'=>$o->channel==='online'||$o->service_type==='delivery',
    'items'=>$o->items->map(fn($i)=>['id'=>$i->id,'name'=>$i->name,'barcode'=>$i->variant?->barcode,'productBarcode'=>$i->variant?->product?->barcode,'sku'=>$i->variant?->sku,'productSku'=>$i->variant?->product?->sku,'left'=>max(0,round($i->quantity-$i->returned_quantity-($reserved[$i->id]??0),3))])->values()->all(),
]])->all();
@endphp
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const orderData=@json($orderData),oldItems=@json(old('items',[])),form=document.getElementById('sales-return-form');
    const select=document.getElementById('ret-return-order'),holder=document.getElementById('ret-return-items'),status=document.getElementById('ret-return-status');
    const receipt=document.getElementById('return-received'),receiptLabel=document.getElementById('return-receipt-label'),submit=document.getElementById('return-submit');
    let restore=true;
    const render=()=>{
        holder.replaceChildren();const order=orderData[select.value];let n=0;
        receiptLabel.hidden=!order?.delivery;receipt.required=!!order?.delivery;receipt.disabled=!order?.delivery;
        for(const item of order?.items||[]){
            if(item.left<=0)continue;
            const old=restore?Object.values(oldItems).find(row=>Number(row.order_item_id)===Number(item.id)):null;
            const row=document.createElement('tr');row.dataset.itemId=String(item.id);
            const label=document.createElement('td');label.textContent=item.name+(item.barcode?' · '+item.barcode:'');
            const left=document.createElement('td');left.textContent=String(item.left);
            const amount=document.createElement('td'),id=document.createElement('input'),qty=document.createElement('input');
            id.type='hidden';id.name=`items[${n}][order_item_id]`;id.value=item.id;
            qty.className='ret-input';qty.type='number';qty.min='0';qty.max=String(item.left);qty.step='0.001';qty.value=old?.quantity??0;qty.name=`items[${n}][quantity]`;qty.setAttribute('aria-label',@json(t('Return quantity','ফেরতের পরিমাণ'))+' '+item.name);qty.style.maxWidth='150px';amount.append(id,qty);
            const stock=document.createElement('td'),off=document.createElement('input'),on=document.createElement('input'),stockLabel=document.createElement('label');
            off.type='hidden';off.name=`items[${n}][restock]`;off.value='0';on.type='checkbox';on.name=off.name;on.value='1';on.checked=old?String(old.restock??1)!=='0':true;
            stockLabel.append(off,on,document.createTextNode(' '+@json(t('Sellable','বিক্রয়যোগ্য'))));stock.append(stockLabel);
            row.append(label,left,amount,stock);holder.append(row);n++;
        }
        if(!n){const row=document.createElement('tr'),cell=document.createElement('td');cell.colSpan=4;cell.textContent=select.value?@json(t('No quantity available. Review pending returns first.','অবশিষ্ট পরিমাণ নেই। অপেক্ষমাণ রিটার্ন আগে পর্যালোচনা করুন।')):@json(t('Select an order to see its items.','পণ্য দেখতে একটি অর্ডার নির্বাচন করুন।'));row.append(cell);holder.append(row);}
        submit.disabled=!n;restore=false;status.textContent='';
    };
    select.addEventListener('change',render);render();
    const scan=document.getElementById('ret-return-scan');
    scan.addEventListener('keydown',event=>{
        if(event.key!=='Enter')return;event.preventDefault();const term=scan.value.trim().toLowerCase();if(!term)return;
        const matches=(orderData[select.value]?.items||[]).filter(item=>item.left>0&&[item.barcode,item.productBarcode,item.sku,item.productSku].some(value=>String(value??'').toLowerCase()===term));
        if(matches.length!==1){status.textContent=@json(t('Choose the order and item manually if no unique barcode matches.','একটি নির্দিষ্ট বারকোড না মিললে অর্ডার ও পণ্য নিজে নির্বাচন করুন।'));return;}
        const row=Array.from(holder.children).find(row=>row.dataset.itemId===String(matches[0].id)),qty=row?.querySelector('input[type="number"]');if(!qty)return;
        qty.value=String(Math.min(Number(qty.max),Number(qty.value||0)+1));scan.value='';status.textContent='';qty.focus();
    });
    form.addEventListener('submit',event=>{
        if(form.dataset.submitting==='1'){event.preventDefault();return;}
        if(!Array.from(holder.querySelectorAll('input[type="number"]')).some(input=>Number(input.value)>0)){
            event.preventDefault();status.textContent=@json(t('Enter a quantity for at least one item.','অন্তত একটি পণ্যের পরিমাণ লিখুন।'));return;
        }
        if(!form.checkValidity())return;
        form.dataset.submitting='1';form.setAttribute('aria-busy','true');setTimeout(()=>submit.disabled=true,0);
    });
});
</script>
@endif
</main></div>
@endsection

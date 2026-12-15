@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.shared.list-ui.styles')
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
 <div class="ret-title cfg-heading">
  <div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button>
  <div class="cfg-eyebrow">{{ t('Sales','বিক্রয়') }} / {{ t('Orders','অর্ডার') }}</div>
  <h1>{{ t('Unified Order List','সব অর্ডারের তালিকা') }}</h1>
  <p>{{ t('Online, Admin, POS and Restaurant in one branch-aware workspace.','অনলাইন, অ্যাডমিন, পস ও রেস্টুরেন্টের সব অর্ডার একটি তালিকায়।') }}</p></div>
  @if($salesPermissions['create'] ?? false)<a class="ret-btn" href="{{ route('business.admin.sales.orders.create') }}">+ {{ t('New order','নতুন অর্ডার') }}</a>@endif
 </div>
 @if(session('success'))<div class="ret-toast">{{ session('success') }}</div>@endif
 @if($errors->any())<div class="ret-error" role="alert">{{ $errors->first() }}</div>@endif
 @php
 $originLabels=['admin'=>['Admin','অ্যাডমিন'],'online'=>['Online','অনলাইন'],'pos'=>['Retail POS','রিটেইল পস'],'restaurant'=>['Restaurant POS','রেস্টুরেন্ট পস']];
 $serviceLabels=['dine_in'=>['Dine-in','ডাইন-ইন'],'takeaway'=>['Takeaway','টেকঅ্যাওয়ে'],'delivery'=>['Delivery','ডেলিভারি'],'counter'=>['Counter','কাউন্টার']];
 $kitchenLabels=['not_sent'=>['Not sent','পাঠানো হয়নি'],'draft'=>['Not sent','পাঠানো হয়নি'],'queued'=>['Queued','অপেক্ষমাণ'],'preparing'=>['Preparing','প্রস্তুত হচ্ছে'],'ready'=>['Ready','প্রস্তুত'],'served'=>['Served','পরিবেশিত'],'mixed'=>['In progress','চলমান']];
 $value=fn($key)=>is_scalar(request($key))?(string)request($key):'';
 $selectLabels=[
 'source'=>[['admin','Admin','অ্যাডমিন'],['online','Online','অনলাইন'],['pos','Retail POS','রিটেইল পস'],['restaurant','Restaurant POS','রেস্টুরেন্ট পস']],
 'confirmation'=>[['pending','Unconfirmed','কনফার্ম হয়নি'],['confirmed','Confirmed','কনফার্মড']],
 'payment'=>[['unpaid','Unpaid','অপরিশোধিত'],['partial','Part paid','আংশিক'],['paid','Paid','পরিশোধিত']],
 'service'=>[['dine_in','Dine-in','ডাইন-ইন'],['takeaway','Takeaway','টেকঅ্যাওয়ে'],['delivery','Delivery','ডেলিভারি'],['counter','Counter','কাউন্টার']],
 'kitchen'=>[['not_sent','Not sent','পাঠানো হয়নি'],['queued','Queued','অপেক্ষমাণ'],['preparing','Preparing','প্রস্তুত হচ্ছে'],['ready','Ready','প্রস্তুত'],['served','Served','পরিবেশিত']],
 'delivery'=>[['pending','Pending','অপেক্ষমাণ'],['packed','Packed','প্যাক করা'],['shipped','Shipped','পাঠানো'],['delivered','Delivered','পৌঁছেছে']],
 'approval'=>[['Pending','Pending','অপেক্ষমাণ'],['Approved','Approved','অনুমোদিত'],['Rejected','Rejected','প্রত্যাখ্যাত'],['Cancelled','Cancelled','বাতিল']],
 'posting'=>[['not_posted','Not posted','পোস্ট হয়নি'],['posting','Posting','পোস্ট হচ্ছে'],['posted','Posted','পোস্ট হয়েছে']]
 ];
 @endphp
 <style>
 .uo-filters{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0 16px;padding:12px;background:var(--white,#fff);border:1px solid var(--border,#e2e8f0);border-radius:14px}
 .uo-filters select,.uo-filters input{min-width:122px;max-width:170px;flex:1;padding:10px 11px;border:1px solid var(--border,#cbd5e1);border-radius:9px;background:var(--white,#fff);color:var(--text,#132238)}
 .uo-filters input[type=date]{min-width:150px}.uo-chip{display:inline-flex;align-items:center;gap:4px;font-size:11px;padding:4px 8px;border-radius:99px;border:1px solid var(--border,#d2d8e0);color:var(--text,#334155);font-weight:650;white-space:nowrap}
 .uo-chip.good{background:rgba(16,185,129,.11);border-color:rgba(16,185,129,.3)}.uo-chip.wait{background:rgba(245,158,11,.11);border-color:rgba(245,158,11,.3)}.uo-chip.bad{background:rgba(239,68,68,.09);border-color:rgba(239,68,68,.24)}
 .uo-grid{white-space:nowrap}.uo-grid td{vertical-align:middle}.uo-grid .uo-customer{min-width:135px;max-width:230px;white-space:normal}.uo-muted{font-size:11px;opacity:.72;display:block;margin-top:4px}.uo-actions{display:flex;flex-wrap:wrap;gap:5px;align-items:center;min-width:180px}.uo-actions .ret-btn{font-size:11px;padding:6px 8px}.uo-action-status{font-size:11px;opacity:.75}
 .uo-inline{display:inline-flex;align-items:center;gap:4px}.uo-inline select{max-width:118px;padding:6px;border-radius:7px;background:var(--white,#fff);color:var(--text,#111);border:1px solid var(--border,#cbd5e1)}
 .uo-grid thead th{font-size:12px}.uo-grid td{font-size:12px}
 @media(max-width:680px){.uo-filters{padding:10px}.uo-filters select,.uo-filters input{min-width:calc(50% - 8px);max-width:none}.uo-actions{min-width:220px}}
 </style>
 <form class="uo-filters" method="GET" id="uo-filters">
  @foreach($selectLabels as $field=>$options)
   <select name="{{ $field }}" aria-label="{{ ucfirst($field) }}">
    <option value="">{{ t(ucfirst($field).' · All',ucfirst($field).' · সব') }}</option>
    @foreach($options as [$id,$en,$bn])<option value="{{ $id }}" @selected($value($field)===$id)>{{ t($en,$bn) }}</option>@endforeach
   </select>
  @endforeach
  <input aria-label="{{ t('From date','শুরু তারিখ') }}" type="date" name="from" value="{{ $value('from') }}">
  <input aria-label="{{ t('To date','শেষ তারিখ') }}" type="date" name="to" value="{{ $value('to') }}">
  <button class="ret-btn" type="submit">{{ t('Apply filters','ফিল্টার') }}</button>
  <a href="{{ url()->current() }}" class="ret-btn alt">{{ t('Reset','রিসেট') }}</a>
 </form>
 @php
 $columns=['order_no'=>'Order','channel'=>'Source','service_type'=>'Service','customer_name'=>'Customer','total'=>'Total','paid'=>'Paid','status'=>'Status','approval_status'=>'Approval','posting_status'=>'Posting','delivery_status'=>'Delivery','created_at'=>'Date'];
 $uoRestaurantUrl=route('business.admin.sales.restaurant-pos.send',['order'=>'__ORDER__']);
 $uoRestaurantServeUrl=route('business.admin.sales.restaurant-pos.serve',['order'=>'__ORDER__']);
 $uoKitchenError=t('Action failed. Refresh the order.','কাজ হয়নি। অর্ডার রিফ্রেশ করুন।');
 $filterId='uo-cols';$perPage=(int)request('per_page',15);if(!in_array($perPage,[10,15,25,50,100],true))$perPage=15;
 @endphp
 <section class="cfg-panel" data-listui-root>
  <form method="GET" id="{{ $filterId }}" class="cfg-toolbar cfg-customers-toolbar listui-toolbar" data-listui-form>
   @foreach(request()->except(['per_page','page','export','f']) as $p=>$v)@if(is_scalar($v))<input type="hidden" name="{{ $p }}" value="{{ $v }}">@endif @endforeach
   <div class="cfg-toolbar-actions listui-controls">
    <select class="cfg-input cfg-small listui-perpage" name="per_page" aria-label="{{ t('Rows per page','প্রতি পৃষ্ঠায়') }}" onchange="this.form.requestSubmit()">@foreach([10,15,25,50,100] as $n)<option value="{{ $n }}" @selected($perPage===$n)>{{ $n }} {{ t('per page','প্রতি পৃষ্ঠা') }}</option>@endforeach</select>
    <button class="cfg-btn cfg-action-icon cfg-filter-toggle" type="button" data-listui-toggle aria-expanded="true"><span data-listui-toggle-label>{{ t('Hide column filters','কলাম ফিল্টার লুকান') }}</span></button>
    <a href="{{ url()->current() }}" class="cfg-btn cfg-action-icon" title="{{ t('Reset','রিসেট') }}">↺ {{ t('Reset','রিসেট') }}</a>
    <a class="cfg-btn cfg-action-icon cfg-export-excel" data-listui-export="excel" href="{{ request()->fullUrlWithQuery(['export'=>'excel','page'=>null]) }}">Excel</a>
    <a class="cfg-btn cfg-action-icon cfg-export-pdf" data-listui-export="pdf" href="{{ request()->fullUrlWithQuery(['export'=>'pdf','page'=>null]) }}">PDF</a>
   </div>
  </form>
  <div class="cfg-table-scroll listui-table-scroll">
   <table class="cfg-table uo-grid"><thead><tr>
    @foreach($columns as $field=>$label)<th><a href="{{ request()->fullUrlWithQuery(['sort'=>$field,'dir'=>request('sort')===$field&&request('dir')==='asc'?'desc':'asc','page'=>1]) }}">{{ t($label,['Order'=>'অর্ডার','Source'=>'উৎস','Service'=>'সার্ভিস','Customer'=>'গ্রাহক','Total'=>'মোট','Paid'=>'পরিশোধিত','Status'=>'অবস্থা','Approval'=>'অনুমোদন','Posting'=>'পোস্টিং','Delivery'=>'ডেলিভারি','Date'=>'তারিখ'][$label]) }}</a></th>@endforeach
    <th>{{ t('Payment','পেমেন্ট') }}</th><th>{{ t('Kitchen','কিচেন') }}</th><th>{{ t('Courier','কুরিয়ার') }}</th><th data-admin-actions>{{ t('Actions','অ্যাকশন') }}</th>
   </tr><tr class="cfg-filter-row listui-filter-row" data-listui-filter-row>
    @foreach($columns as $field=>$label)<th>@if($field==='approval_status')@include('public.business.admin.shared.list-ui.approval-filter',['filterForm'=>$filterId])@else<input class="cfg-input ret-input" form="{{ $filterId }}" name="f[{{ $field }}]" value="{{ is_scalar(request('f.'.$field))?request('f.'.$field):'' }}" placeholder="{{ t('Filter','ফিল্টার') }}" aria-label="{{ $label }}">@endif</th> @endforeach
    <th></th><th></th><th></th><th><button class="cfg-btn cfg-primary" form="{{ $filterId }}">{{ t('Go','যান') }}</button></th>
   </tr></thead><tbody>
   @forelse($records as $order)
    @php
     $origin=$originLabels[$order->channel]??[$order->channel,$order->channel];
     $service=$order->service_type ?: ($order->channel==='online'?'delivery':($order->channel==='pos'?'counter':null));
     $serviceName=$serviceLabels[$service]??[$service?:'—',$service?:'—'];
     $due=max(0,round((float)$order->total-(float)$order->paid-(float)$order->credited,2));
     $payment=$due<=0&&$order->total>0?'paid':($order->paid>0?'partial':'unpaid');
     $confirm=($order->channel!=='online')?null:($order->status==='confirmed'&&($order->posting_status===null||$order->posting_status==='posted')&&$order->approval_status==='Approved'?'confirmed':'pending');
     $kitchen=$order->channel==='restaurant'?\App\Services\Public\Business\Admin\Sales\Orders\OrderWorkspace::kitchenLabel($kitchenByOrder[$order->id]??[]):null;
     $shipment=$shipments[$order->id]??null;
     $posted=$order->posting_status===null||($order->posting_status==='posted'&&$order->approval_status==='Approved');
    @endphp
    <tr data-audit-table="orders" data-audit-id="{{ $order->id }}">
     <td><strong>{{ $order->order_no }}</strong><span class="uo-muted">#{{ $order->id }}</span></td>
     <td><span class="uo-chip">{{ t(...$origin) }}</span>@if($confirm)<span class="uo-muted">{{ $confirm==='confirmed'?t('Confirmed','নিশ্চিত'):t('Awaiting confirmation','নিশ্চিত নয়') }}</span>@endif</td>
     <td>{{ t(...$serviceName) }} @if($order->dining_table_id)<span class="uo-muted">{{ t('Table','টেবিল') }} #{{ $order->dining_table_id }}</span>@endif</td>
     <td class="uo-customer">{{ $order->customer_name?:t('Walk-in','ওয়াক-ইন') }}<span class="uo-muted">{{ $order->customer_phone }}</span></td>
     <td>৳{{ number_format((float)$order->total,2) }}</td><td>৳{{ number_format((float)$order->paid,2) }}</td>
     <td><span class="uo-chip {{ in_array($order->status,['cancelled','returned'],true)?'bad':($order->status==='confirmed'?'good':'wait') }}">{{ $order->status }}</span></td>
     <td>@include('portals.partials.approval-status',['approvalRecord'=>$order])</td>
     <td><span class="uo-chip {{ $posted?'good':'wait' }}">{{ $order->posting_status?:t('Legacy','পুরোনো') }}</span></td>
     <td><span class="uo-chip {{ $order->delivery_status==='delivered'?'good':'wait' }}">{{ $order->delivery_status }}</span></td>
     <td>{{ $order->created_at?->format('d M Y') }}<span class="uo-muted">{{ $order->created_at?->format('H:i') }}</span></td>
     <td><span class="uo-chip {{ $payment==='paid'?'good':'wait' }}">{{ t(['paid'=>'Paid','partial'=>'Part paid','unpaid'=>'Unpaid'][$payment],['paid'=>'পরিশোধিত','partial'=>'আংশিক','unpaid'=>'বাকি'][$payment]) }}</span>@if($due>0)<span class="uo-muted">৳{{ number_format($due,2) }} {{ t('due','বাকি') }}</span>@endif</td>
     <td>@if($kitchen)<span class="uo-chip {{ $kitchen==='served'?'good':'wait' }}">{{ t(...($kitchenLabels[$kitchen]??[$kitchen,$kitchen])) }}</span>@else<span class="uo-muted">—</span>@endif</td>
     <td>@if($shipment)<span class="uo-chip">{{ ucfirst($shipment->provider) }}</span><span class="uo-muted">{{ $shipment->consignment_id?:$shipment->status }}</span>@else<span class="uo-muted">—</span>@endif</td>
     <td>
      <div class="uo-actions">
       <a class="ret-btn alt" href="{{ route('business.admin.sales.orders.show',['order'=>$order->id]) }}">{{ t('Details','বিস্তারিত') }}</a>
       @if($order->channel==='restaurant' && $canRestaurant)<a class="ret-btn alt" href="{{ route('business.admin.sales.restaurant-pos.index',['order'=>$order->id]) }}">{{ t('Open POS','পস খুলুন') }}</a>@endif
       @if($order->channel==='restaurant' && $canRestaurant && ($restaurantPermissions['update']??false) && in_array($order->status,['draft','confirmed'],true) && $order->approval_status==='Approved')
        @if($kitchen==='not_sent')<button type="button" class="ret-btn alt" data-kitchen-action="send" data-order="{{ $order->id }}" data-version="{{ $order->restaurant_version }}">{{ t('Send KOT','কিচেনে পাঠান') }}</button>@endif
        @if($kitchen==='ready')<button type="button" class="ret-btn alt" data-kitchen-action="serve" data-order="{{ $order->id }}" data-version="{{ $order->restaurant_version }}">{{ t('Mark served','পরিবেশিত') }}</button>@endif
       @endif
       @if($order->channel==='online' && $canOnline && ($onlinePermissions['update']??false) && $confirm==='pending' && in_array($order->status,['draft','confirmed'],true))
        <form method="POST" action="{{ route('business.admin.ecommerce.online-orders.online-order-list.submit',['order'=>$order->id]) }}">@csrf<button class="ret-btn" type="submit">{{ t('Submit approval','অনুমোদনে পাঠান') }}</button></form>
       @endif
       @if($order->channel==='online' && $canLogistics && $posted && ($deliveryPermissions['update']??false) && $order->status==='confirmed' && $order->delivery_status!=='delivered')
        <form method="POST" class="uo-inline" action="{{ route('business.admin.logistics.delivery.delivery-list.update',['record'=>$order->id]) }}">@csrf @method('PUT')
         <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
         <select name="delivery_status" aria-label="{{ t('Delivery status','ডেলিভারি স্ট্যাটাস') }}">
          @foreach(['pending','packed','shipped','delivered'] as $state)<option value="{{ $state }}" @selected($order->delivery_status===$state)>{{ ucfirst($state) }}</option>@endforeach
         </select><button type="submit" class="ret-btn alt">{{ t('Update','আপডেট') }}</button>
        </form>
       @endif
       @if($order->channel==='restaurant'&&$canRestaurant&&$posted&&$order->status==='confirmed')<a class="ret-btn alt" href="{{ route('business.admin.sales.restaurant-pos.receipt',['order'=>$order->id]) }}" target="_self">{{ t('Bill','বিল') }}</a>@endif
       @if($order->channel==='online' && $canLogistics && $posted && !$shipment)<a class="ret-btn alt" href="{{ route('business.admin.logistics.courier.courier-booking.index',['order_id'=>$order->id]) }}">{{ t('Courier','কুরিয়ার') }}</a>@endif
      </div>
     </td>
    </tr>
   @empty<tr><td class="cfg-empty" colspan="15">{{ t('No orders match your filters.','এই ফিল্টারে কোনো অর্ডার পাওয়া যায়নি।') }}</td></tr>@endforelse
   </tbody></table>
  </div>
  @include('public.business.admin.shared.list-ui.pagination',['paginator'=>$records])
 </section>
</main></div>
@include('public.business.admin.shared.list-ui.scripts')
<script>
(function(){
 const sendUrl=@js($uoRestaurantUrl);
 const serveUrl=@js($uoRestaurantServeUrl);
 const csrf=@js(csrf_token());
 document.querySelectorAll('[data-kitchen-action]').forEach(function(button){
  button.addEventListener('click', async function(){
   if(button.disabled)return;button.disabled=true;
   const href=(button.dataset.kitchenAction==='send'?sendUrl:serveUrl).replace('__ORDER__',encodeURIComponent(button.dataset.order));
   try{
    const r=await fetch(href,{method:'POST',credentials:'same-origin',headers:{'X-CSRF-TOKEN':csrf,'Accept':'application/json','Content-Type':'application/json'},body:JSON.stringify({version:Number(button.dataset.version)})});
    const data=await r.json();
    if(!r.ok||!data.success){throw new Error(data.message||data.error||'Unable to update kitchen status.');}
    window.location.reload();
   }catch(error){alert(error.message||@js($uoKitchenError));button.disabled=false;}
  });
 });
})();
</script>
@endsection

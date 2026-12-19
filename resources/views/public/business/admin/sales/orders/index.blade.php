@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.shared.list-ui.styles')
@include('public.business.admin.sales.orders.partials.styles')
@include('public.business.admin.sidebar')<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
 <div class="ret-title"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle aria-label="{{ t('Open menu','মেনু খুলুন') }}">☰</button><h1>{{ $title }}</h1><p>{{ $onlineOnly?t('Orders placed through your online store.','আপনার অনলাইন স্টোর থেকে আসা অর্ডার।'):t('Create, prepare and hand over orders from one workspace.','এক জায়গা থেকে অর্ডার তৈরি, প্রস্তুত ও হস্তান্তর করুন।') }}</p></div></div>
 @include('public.business.admin.sales.orders.partials.navigation')
 @if($errors->any())<div class="ret-error" role="alert">{{ $errors->first() }}</div>@endif
 @php
  $value=fn($key)=>is_scalar(request($key))?(string)request($key):'';
  $statusLabels=['draft'=>t('Awaiting confirmation','নিশ্চিত হওয়ার অপেক্ষায়'),'confirmed'=>t('Confirmed','নিশ্চিত'),'cancelled'=>t('Cancelled','বাতিল'),'returned'=>t('Returned','রিটার্ন')];
  $typeLabels=['standard'=>t('Order','অর্ডার'),'retail_pos'=>t('Retail POS','রিটেইল পস'),'restaurant'=>t('Restaurant POS','রেস্টুরেন্ট পস')];
  $serviceLabels=['counter'=>t('Counter','কাউন্টার'),'takeaway'=>t('Takeaway','টেকঅ্যাওয়ে'),'delivery'=>t('Delivery','ডেলিভারি'),'dine_in'=>t('Dine-in','ডাইন-ইন')];
  $kitchenLabels=['not_sent'=>t('Not sent','পাঠানো হয়নি'),'queued'=>t('Queued','অপেক্ষমাণ'),'preparing'=>t('Preparing','প্রস্তুত হচ্ছে'),'ready'=>t('Ready','প্রস্তুত'),'served'=>t('Handed over','হস্তান্তর হয়েছে'),'mixed'=>t('Partly prepared','আংশিক প্রস্তুত')];
  $extraFilters=[
   'kind'=>[t('Order type','অর্ডারের ধরন'),$typeLabels],
   'service'=>[t('Fulfillment','সরবরাহের ধরন'),$serviceLabels],
   'kitchen'=>[t('Kitchen','কিচেন'),array_diff_key($kitchenLabels,['mixed'=>true])],
   'approval'=>[t('Approval','অনুমোদন'),['Pending'=>t('Pending','অপেক্ষমাণ'),'Approved'=>t('Approved','অনুমোদিত'),'Rejected'=>t('Rejected','প্রত্যাখ্যাত'),'Cancelled'=>t('Cancelled','বাতিল')]],
   'delivery'=>[t('Delivery status','ডেলিভারির অবস্থা'),$deliveryLabels],
  ];
  if($onlineOnly)$extraFilters['confirmation']=[t('Confirmation','নিশ্চিতকরণ'),['pending'=>t('Awaiting confirmation','নিশ্চিত হয়নি'),'confirmed'=>t('Confirmed','নিশ্চিত')]];
  $extraOpen=collect(array_keys($extraFilters))->contains(fn($field)=>$value($field)!=='')||$value('from')!==''||$value('to')!=='';
 @endphp
 <form method="GET" class="order-filter">
  <div class="order-filter-main">
   <div class="ret-field order-search"><label for="order-search">{{ t('Search orders','অর্ডার খুঁজুন') }}</label><input id="order-search" class="ret-input" name="q" type="search" maxlength="100" value="{{ $value('q') }}" placeholder="{{ t('Order number, name or phone','অর্ডার নম্বর, নাম বা ফোন') }}"></div>
   @unless($onlineOnly)<div class="ret-field"><label for="order-source">{{ t('Channel','চ্যানেল') }}</label><select class="ret-input" name="source" id="order-source"><option value="">{{ t('All channels','সব চ্যানেল') }}</option><option value="online" @selected($value('source')==='online')>{{ t('Online','অনলাইন') }}</option><option value="admin" @selected($value('source')==='admin')>{{ t('Admin','অ্যাডমিন') }}</option></select></div>@endunless
   <div class="ret-field"><label for="order-state">{{ t('Order status','অর্ডারের অবস্থা') }}</label><select class="ret-input" name="state" id="order-state"><option value="">{{ t('All statuses','সব অবস্থা') }}</option>@foreach($statusLabels as $key=>$label)<option value="{{ $key }}" @selected($value('state')===$key)>{{ $label }}</option>@endforeach</select></div>
   <div class="ret-field"><label for="order-payment">{{ t('Payment','পেমেন্ট') }}</label><select class="ret-input" name="payment" id="order-payment"><option value="">{{ t('All payments','সব পেমেন্ট') }}</option>@foreach(['unpaid'=>t('Unpaid','অপরিশোধিত'),'partial'=>t('Part paid','আংশিক পরিশোধিত'),'paid'=>t('Paid','পরিশোধিত')] as $key=>$label)<option value="{{ $key }}" @selected($value('payment')===$key)>{{ $label }}</option>@endforeach</select></div>
   <div class="order-filter-buttons"><button class="ret-btn" type="submit">{{ t('Filter','ফিল্টার') }}</button><a class="ret-btn alt" href="{{ url()->current() }}">{{ t('Reset','রিসেট') }}</a></div>
  </div>
  <details class="order-filter-more" @if($extraOpen) open @endif><summary>{{ t('More filters','আরও ফিল্টার') }}</summary><div class="order-filter-extra">
   @foreach($extraFilters as $name=>[$label,$choices])<div class="ret-field"><label for="order-filter-{{ $name }}">{{ $label }}</label><select class="ret-input" name="{{ $name }}" id="order-filter-{{ $name }}"><option value="">{{ t('All','সব') }}</option>@foreach($choices as $key=>$choice)<option value="{{ $key }}" @selected($value($name)===$key)>{{ $choice }}</option>@endforeach</select></div>@endforeach
   <div class="ret-field"><label for="order-from">{{ t('From date','শুরু তারিখ') }}</label><input class="ret-input" type="date" id="order-from" name="from" value="{{ $value('from') }}"></div><div class="ret-field"><label for="order-to">{{ t('To date','শেষ তারিখ') }}</label><input class="ret-input" type="date" id="order-to" name="to" value="{{ $value('to') }}"></div>
  </div></details>
 </form>
 <section class="cfg-panel" data-listui-root>
  <div class="order-list-toolbar"><strong>{{ number_format($records->total()) }} {{ t('orders','টি অর্ডার') }}</strong><div class="order-list-tools">
   <form method="GET">@foreach(request()->except(['per_page','page','export']) as $name=>$val)@if(is_scalar($val))<input type="hidden" name="{{ $name }}" value="{{ $val }}">@endif @endforeach<select name="per_page" class="ret-input" aria-label="{{ t('Rows per page','প্রতি পৃষ্ঠায় সারি') }}" onchange="this.form.requestSubmit()">@foreach([10,15,25,50,100] as $n)<option value="{{ $n }}" @selected((int)request('per_page',15)===$n)>{{ $n }} {{ t('rows','সারি') }}</option>@endforeach</select></form>
   <a class="ret-btn alt" href="{{ request()->fullUrlWithQuery(['export'=>'excel','page'=>null]) }}">Excel</a><a class="ret-btn alt" href="{{ request()->fullUrlWithQuery(['export'=>'pdf','page'=>null]) }}">PDF</a>
  </div></div>
  <div class="cfg-table-scroll listui-table-scroll"><table class="cfg-table order-table"><thead><tr>
   @foreach(['order_no'=>t('Order','অর্ডার'),'customer_name'=>t('Customer','গ্রাহক'),'total'=>t('Amount','পরিমাণ'),'status'=>t('Progress','অগ্রগতি'),'delivery_status'=>t('Fulfillment','সরবরাহ'),'created_at'=>t('Created','তৈরির সময়')] as $field=>$label)<th @if($field==='total') class="order-money" @endif><a href="{{ request()->fullUrlWithQuery(['sort'=>$field,'dir'=>$value('sort')===$field&&$value('dir')==='asc'?'desc':'asc','page'=>1]) }}">{{ $label }}</a></th>@endforeach
   <th data-admin-actions>{{ t('Actions','অ্যাকশন') }}</th>
  </tr></thead><tbody>
  @forelse($records as $order)
   @php
    $kitchen=\App\Services\Public\Business\Admin\Sales\Orders\OrderWorkspace::kitchenLabel($kitchenByOrder[$order->id]??[]);
    $due=$order->status==='cancelled'?0:max(0,round((float)$order->total-(float)$order->paid-(float)$order->credited,2));
    $payment=$due<=0?'paid':((float)$order->paid>0?'partial':'unpaid');
    $service=$order->service_type?:($order->channel==='online'?'delivery':'counter');
    $shipment=$shipments[$order->id]??null;
    $posted=$order->posting_status==='posted'||($order->posting_status===null&&$order->approval_input===null&&$order->status==='confirmed');
   @endphp
   <tr data-audit-table="orders" data-audit-id="{{ $order->id }}">
    <td class="order-number"><strong>@if($canOrders)<a href="{{ route('business.admin.sales.orders.show',['order'=>$order->id]) }}">{{ $order->order_no }}</a>@else{{ $order->order_no }}@endif</strong><div class="order-stack"><span class="order-chip {{ $order->channel==='online'?'blue':'' }}">{{ $order->channel==='online'?t('Online','অনলাইন'):t('Admin','অ্যাডমিন') }}</span>@if($order->order_type!=='standard')<span class="order-chip">{{ $typeLabels[$order->order_type]??$typeLabels['standard'] }}</span>@endif</div>
     <div class="order-mobile-summary"><strong>{{ $order->customer_name?:t('Walk-in customer','সাধারণ ক্রেতা') }}</strong>@if($order->customer_phone)<span>{{ $order->customer_phone }}</span>@endif<span>{{ t('Total','মোট') }} <strong>{{ number_format((float)$order->total,2) }}</strong>@if($order->status!=='cancelled') · {{ $payment==='paid'?($order->credited>0?t('Settled','সমন্বিত'):t('Paid','পরিশোধিত')):t('Due','বকেয়া').' '.number_format($due,2) }}@endif</span><span>{{ $statusLabels[$order->status]??t('In progress','চলমান') }} · {{ $service==='delivery'?($deliveryLabels[$order->delivery_status]??'—'):($serviceLabels[$service]??'—') }}</span>@if($kitchen!=='not_sent')<span>{{ t('Kitchen','কিচেন') }}: {{ $kitchenLabels[$kitchen] }}</span>@endif</div>
    </td>
    <td class="order-customer">{{ $order->customer_name?:t('Walk-in customer','সাধারণ ক্রেতা') }}@if($order->customer_phone)<span class="order-muted">{{ $order->customer_phone }}</span>@endif</td>
    <td class="order-money"><strong>{{ number_format((float)$order->total,2) }}</strong>@if($order->status!=='cancelled')<span class="order-muted">{{ $payment==='paid'?($order->credited>0?t('Settled','সমন্বিত'):t('Paid','পরিশোধিত')):t('Due','বকেয়া').' '.number_format($due,2) }}</span>@endif</td>
    <td><span class="order-chip {{ in_array($order->status,['cancelled','returned'],true)?'bad':($posted?'good':'wait') }}">{{ $statusLabels[$order->status]??t('In progress','চলমান') }}</span>@if(!$posted&&$order->status!=='cancelled')<span class="order-muted">@include('portals.partials.approval-status',['approvalRecord'=>$order])</span>@endif @if($kitchen!=='not_sent')<span class="order-muted">{{ t('Kitchen','কিচেন') }}: {{ $kitchenLabels[$kitchen] }}</span>@endif</td>
    <td><span>{{ $serviceLabels[$service]??'—' }}</span>@if($service==='delivery')<span class="order-muted">{{ $deliveryLabels[$order->delivery_status]??'—' }}</span>@if($shipment)<span class="order-muted">{{ ucfirst($shipment->provider) }} · {{ $shipment->consignment_id?:t('Booking','বুকিং') }}</span>@endif @endif</td>
    <td class="order-date">{{ $order->created_at?->format('d M Y') }}<span class="order-muted">{{ $order->created_at?->format('h:i A') }}</span></td>
    <td class="order-action-cell">@include('public.business.admin.sales.orders.partials.actions',['detailPage'=>false])</td>
   </tr>
  @empty<tr><td colspan="7" class="order-empty"><strong>{{ t('No orders found','কোনো অর্ডার পাওয়া যায়নি') }}</strong><span class="order-muted">{{ t('Try another filter or create your first order.','অন্য ফিল্টার দিয়ে দেখুন অথবা প্রথম অর্ডার তৈরি করুন।') }}</span></td></tr>@endforelse
  </tbody></table></div>
  @include('public.business.admin.shared.list-ui.pagination',['paginator'=>$records])
 </section>
</main></div>
@include('public.business.admin.shared.list-ui.scripts')
@include('public.business.admin.sales.orders.partials.scripts')
@endsection

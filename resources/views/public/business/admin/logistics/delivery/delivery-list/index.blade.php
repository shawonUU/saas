@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page dlv-page">
@include('public.business.admin.logistics.delivery.delivery-list.styles')
@include('public.business.admin.sidebar')<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
 <header class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle aria-label="{{ t('Open navigation','নেভিগেশন খুলুন') }}">☰</button><div class="cfg-eyebrow">{{ t('Delivery & Logistics','ডেলিভারি ও লজিস্টিকস') }}</div><h1>{{ t('Delivery workspace','ডেলিভারি ব্যবস্থাপনা') }}</h1><p>{{ t('Orders arrive here when Sales marks them Ready for Delivery. Pack, assign and dispatch from one place.','সেলস থেকে ডেলিভারির জন্য প্রস্তুত করলে অর্ডার এখানে আসবে। এখান থেকে প্যাকিং, বাহক নির্ধারণ ও ডেলিভারি করুন।') }}</p></div></header>
 <div class="dlv-stats">
 @foreach(['ready','packed','shipped','failed'] as $value)
 <a class="dlv-stat" href="{{ request()->fullUrlWithQuery(['state'=>$value,'page'=>null]) }}" aria-current="{{ $state===$value?'true':'false' }}"><small>{{ $labels[$value] }}</small><strong>{{ (int)($summary['states'][$value]->orders_count??0) }}</strong><small>{{ t('Open queue','তালিকা দেখুন') }} →</small></a>
 @endforeach
 </div>
 @include('public.business.admin.logistics.delivery.delivery-list.filters')
 <section class="cfg-panel ret-list-card">
 @include('public.business.admin.logistics.delivery.delivery-list.toolbar')
 <div class="ret-table-wrap"><table class="ret-table dlv-table dlv-mobile-table"><thead><tr>
  <th><a href="{{ request()->fullUrlWithQuery(['sort'=>'order_no','dir'=>request('dir')==='asc'?'desc':'asc','page'=>1]) }}">{{ t('Order','অর্ডার') }}</a></th>
  <th>{{ t('Recipient','প্রাপক') }}</th><th>{{ t('Courier / rider','কুরিয়ার / রাইডার') }}</th><th>{{ t('Delivery status','ডেলিভারির অবস্থা') }}</th>
  <th>{{ t('Outstanding','বকেয়া') }}</th><th>{{ t('Ready since','প্রস্তুত হওয়ার সময়') }}</th><th>{{ t('Actions','অ্যাকশন') }}</th>
 </tr></thead><tbody>
 @forelse($records as $record)
 <tr data-audit-table="orders" data-audit-id="{{ $record->id }}">
  <td><a class="dlv-person" href="{{ route($routePrefix.'.show',['record'=>$record->id]) }}">{{ $record->order_no }}</a><span class="dlv-meta">{{ $record->channel==='online'?t('Online','অনলাইন'):t('Admin','অ্যাডমিন') }} · {{ $record->created_at?->format('d M Y') }}</span>@include('public.business.admin.logistics.delivery.delivery-list.mobile-summary',['showCustomer'=>true,'showReceipts'=>false])</td>
  <td><span class="dlv-person">{{ $record->customer_name ?: t('No name','নাম নেই') }}</span><span class="dlv-meta">{{ $record->customer_phone ?: '—' }}</span></td>
  <td>{{ $record->delivery_method==='own_rider'?($record->rider_name?:t('Assign a rider','রাইডার নির্ধারণ করুন')):($record->courier_name?:t('Assign a courier','কুরিয়ার নির্ধারণ করুন')) }}<span class="dlv-meta">{{ $record->delivery_method==='own_rider'?$record->rider_phone:$record->tracking_number }}</span></td>
  <td><span class="dlv-badge" data-state="{{ $record->delivery_status }}">{{ $labels[$record->delivery_status]??$record->delivery_status }}</span>@if(isset($pendingDelivery[$record->id]))<span class="dlv-meta">{{ t('Change awaiting approval','পরিবর্তন অনুমোদনের অপেক্ষায়') }}</span>@endif @if($record->delivery_failure_reason)<span class="dlv-meta">{{ \Illuminate\Support\Str::limit($record->delivery_failure_reason,80) }}</span>@endif</td>
  <td class="dlv-amount"><strong>{{ number_format(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::due($record),2) }}</strong><span class="dlv-meta">{{ t('Order total','অর্ডারের মোট') }} {{ number_format((float)$record->total,2) }}</span></td>
  <td>{{ $record->delivery_ready_at?->format('d M Y, h:i A') ?: '—' }}</td>
  <td><a class="ret-btn alt" href="{{ route($routePrefix.'.show',['record'=>$record->id]) }}">{{ ($permissions['update']??false)?t('Manage','পরিচালনা'):t('View','দেখুন') }}</a></td>
 </tr>
 @empty
 <tr><td colspan="7"><div class="dlv-empty"><strong>{{ t('No deliveries in this queue.','এই তালিকায় কোনো ডেলিভারি নেই।') }}</strong><p>{{ t('Open an approved delivery order in Sales and choose Ready for Delivery, or adjust your filters.','সেলস থেকে অনুমোদিত ডেলিভারি অর্ডার খুলে ডেলিভারির জন্য প্রস্তুত করুন অথবা ফিল্টার পরিবর্তন করুন।') }}</p></div></td></tr>
 @endforelse
 </tbody></table></div>
 @include('public.business.admin.shared.list-ui.pagination',['paginator'=>$records])
 </section>
</main></div>
@include('public.business.admin.shared.list-ui.scripts')
@endsection

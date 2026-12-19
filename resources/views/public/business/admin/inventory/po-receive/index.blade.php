@extends('public.business.admin.layout')
@section('content')
@php
 $stateLabels=['approved'=>t('Ready to receive','গ্রহণের জন্য প্রস্তুত'),'partially_received'=>t('Partially received','আংশিক গ্রহণ'),'received'=>t('Fully received','সম্পূর্ণ গ্রহণ')];
 $stateLabels['partial']=$stateLabels['partially_received'];
 $qty=static fn($value)=>rtrim(rtrim(number_format((float)$value,3,'.',''),'0'),'.');
@endphp
<div class="ret-page">
 @include('public.business.admin.retail._styles')
 @include('public.business.admin.inventory.po-receive.styles')
 @include('public.business.admin.sidebar')<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
 <main class="workspace-content">
  <div class="ret-title"><div><h1>{{ t('PO Receive','ক্রয় আদেশ গ্রহণ') }}</h1><p>{{ t('Receive approved purchase orders in full or in parts.','অনুমোদিত ক্রয় আদেশের পণ্য সম্পূর্ণ বা আংশিক গ্রহণ করুন।') }}</p></div>@if($canStockIn)<a class="ret-btn alt" href="{{ route('business.admin.inventory.stock-in.index') }}">{{ t('Direct Stock In','সরাসরি স্টক ইন') }}</a>@endif</div>
  @if(session('success'))<div class="ret-toast" role="status">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="ret-error" role="alert">{{ $errors->first() }}</div>@endif
  <form method="GET" class="ret-card po-receive-filter">
   <div><label for="po-receive-search">{{ t('Purchase order number','ক্রয় আদেশ নম্বর') }}</label><input class="ret-input" id="po-receive-search" name="q" value="{{ is_scalar(request('q'))?request('q'):'' }}" placeholder="{{ t('Search PO number','ক্রয় আদেশ নম্বর খুঁজুন') }}" maxlength="100"></div>
   <div><label for="po-receive-status">{{ t('Receiving status','গ্রহণের অবস্থা') }}</label><select class="ret-input" id="po-receive-status" name="status">@foreach(['open'=>t('Awaiting receipt','গ্রহণ বাকি'),'partial'=>t('Partially received','আংশিক গ্রহণ'),'received'=>t('Fully received','সম্পূর্ণ গ্রহণ'),'all'=>t('All approved orders','সব অনুমোদিত আদেশ')] as $value=>$label)<option value="{{ $value }}" @selected($statusFilter===$value)>{{ $label }}</option>@endforeach</select></div>
   <div><label for="po-receive-size">{{ t('Per page','প্রতি পাতায়') }}</label><select class="ret-input" id="po-receive-size" name="per_page">@foreach([15,25,50,100] as $size)<option value="{{ $size }}" @selected($records->perPage()===$size)>{{ $size }}</option>@endforeach</select></div>
   <div class="ret-actions"><button class="ret-btn" type="submit">{{ t('Filter','ফিল্টার') }}</button><a class="ret-btn alt" href="{{ route('business.admin.inventory.po-receive.index') }}">{{ t('Reset','রিসেট') }}</a></div>
  </form>
  <section class="ret-card">
   <div class="po-receive-head"><h2>{{ t('Purchase orders','ক্রয় আদেশ') }}</h2><span class="po-receive-help">{{ $records->total() }} {{ t('orders','টি আদেশ') }}</span></div>
   <p class="po-receive-help">{{ t('Open an order to see received, pending and available quantities.','গ্রহণ করা, অনুমোদনের অপেক্ষায় থাকা ও উপলব্ধ পরিমাণ দেখতে আদেশ খুলুন।') }}</p>
   <div class="ret-table-wrap" style="margin-top:16px"><table class="ret-table po-receive-table"><thead><tr><th>{{ t('Purchase order','ক্রয় আদেশ') }}</th><th>{{ t('Supplier','সরবরাহকারী') }}</th><th>{{ t('Warehouse','গুদাম') }}</th><th>{{ t('Received / ordered','গ্রহণ / আদেশ') }}</th><th>{{ t('Value','মূল্য') }}</th><th>{{ t('Status','অবস্থা') }}</th><th data-admin-actions>{{ t('Actions','অ্যাকশন') }}</th></tr></thead><tbody>
   @forelse($records as $po)
    @php $supplier=$suppliers[$po->supplier_id]??null; @endphp
    <tr data-audit-table="purchase_orders" data-audit-id="{{ $po->id }}"><td><span class="po-reference">{{ $po->po_no }}</span><span class="po-receive-help" style="display:block">{{ $po->created_at?->format('d M Y') }}</span><div class="po-receive-mobile"><span>{{ $supplier?t($supplier->name,$supplier->name_bn):'—' }}</span><span>{{ $qty($po->total_received) }} / {{ $qty($po->total_ordered) }} · {{ $stateLabels[$po->status] }}</span><span>{{ number_format((float)$po->total,2) }}</span></div></td><td>{{ $supplier?t($supplier->name,$supplier->name_bn):'—' }}</td><td>{{ $po->warehouse?t($po->warehouse->name,$po->warehouse->name_bn):'—' }}</td><td>{{ $qty($po->total_received) }} / {{ $qty($po->total_ordered) }}</td><td>{{ number_format((float)$po->total,2) }}</td><td><span class="po-receive-badge {{ $po->status==='received'?'good':'wait' }}">{{ $stateLabels[$po->status] }}</span></td><td><a class="ret-btn alt" href="{{ route('business.admin.inventory.po-receive.show',['record'=>$po->id]) }}">{{ t('Details','বিস্তারিত') }}</a></td></tr>
   @empty<tr><td colspan="7" class="po-receive-empty">{{ t('No approved purchase orders match this filter.','এই ফিল্টারে কোনো অনুমোদিত ক্রয় আদেশ পাওয়া যায়নি।') }}</td></tr>@endforelse
   </tbody></table></div>
   @include('public.business.admin.shared.list-ui.pagination',['paginator'=>$records])
  </section>
 </main>
</div>
@endsection

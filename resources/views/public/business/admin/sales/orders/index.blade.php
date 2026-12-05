@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow">{{ t('Sales','বিক্রয়') }} / {{ t('Orders','অর্ডার') }}</div><h1>{{ t('Sales & Orders','বিক্রয় ও অর্ডার') }}</h1><p>{{ t('Business workspace','বিজনেস ওয়ার্কস্পেস') }}</p></div></div>
@if(session('success'))<div class="ret-toast">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ret-error">{{ $errors->first() }}</div>@endif
@php $columns=['order_no'=>'Order','channel'=>'Channel','customer_name'=>'Customer','customer_phone'=>'Phone','subtotal'=>'Subtotal','discount'=>'Discount','total'=>'Total','paid'=>'Paid','status'=>'Status','approval_status'=>'Approval','posting_status'=>'Posting','delivery_status'=>'Delivery','created_at'=>'Date']; @endphp
<div class="ret-toolbar"><a class="ret-btn" href="{{ route('business.admin.sales.orders.create') }}">+ {{ t('Open / New','খুলুন / নতুন') }}</a></div>
@php $rowActions='public.business.admin.sales.orders.partials.row-actions'; @endphp
@include('public.business.admin.retail._table')
</main></div>
@endsection

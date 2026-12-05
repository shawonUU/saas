@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">@include('public.business.admin.retail._styles')
@include('public.business.admin.sidebar')<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content"><div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow">{{ t('Purchase','ক্রয়') }} / {{ t('Purchase Orders','ক্রয় অর্ডার') }}</div><h1>{{ t("Purchase Orders","ক্রয় আদেশ") }}</h1><p>{{ t('Business workspace','বিজনেস ওয়ার্কস্পেস') }}</p></div></div>
@if(session('success'))<div class="ret-toast">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ret-error">{{ $errors->first() }}</div>@endif
<div class="ret-card"><a class="ret-btn" href="{{ route('business.admin.purchase.purchase-orders.create') }}">+ {{ t('New Purchase Order','নতুন ক্রয় আদেশ') }}</a></div>@php $columns=['po_no'=>'Order','warehouse_id'=>'Warehouse ID','status'=>'Status','approval_status'=>'Approval','supplier_id'=>'Supplier ID','total'=>'Total','created_at'=>'Created'];$rowActions='public.business.admin.purchase.purchase-orders.partials.row-actions'; @endphp @include('public.business.admin.retail._table')
</main></div>
@endsection

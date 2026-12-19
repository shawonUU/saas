@extends('public.business.admin.layout')
@php($title = t('Restaurant POS', 'রেস্টুরেন্ট পস'))

@push('styles')
    @include('public.business.admin.sales.restaurant-pos.styles')
@endpush

@section('content')
<div class="business-admin-shell restaurant-pos-page" id="restaurant-pos-shell">
    @include('public.business.admin.sidebar')
    <div class="ws-sidebar-overlay" data-ws-sidebar-overlay aria-hidden="true"></div>
    @yield('restaurant-pos-content')
</div>
@endsection

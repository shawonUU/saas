@extends('public.business.admin.layout')
@section('content')
<div class="ret-page">@include('public.business.admin.retail._styles')
@include('public.business.admin.sidebar')<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content"><div class="ret-title"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><h1>{{ t("New Purchase Order","নতুন ক্রয় আদেশ") }}</h1><p>{{ t('Business workspace','বিজনেস ওয়ার্কস্পেস') }}</p></div><div class="ret-actions"><a class="ret-btn alt" href="{{ route('business.admin.dashboard') }}">{{ t('Dashboard','ড্যাশবোর্ড') }}</a></div></div>
@if(session('success'))<div class="ret-toast">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ret-error">{{ $errors->first() }}</div>@endif
<form class="ret-card" method="POST" action="{{ route('business.admin.purchase.purchase-orders.store') }}">@csrf<input type="hidden" name="branch_context_id" value="{{ request()->attributes->get('current_branch')?->id }}"><input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
<div class="ret-grid"><div class="ret-field"><label>{{ t('Receiving Warehouse','পণ্য গ্রহণের গুদাম') }}</label><select name="warehouse_id" class="ret-input" required>@if($warehouses->count()!==1)<option value="">{{ t('Select warehouse','গুদাম নির্বাচন') }}</option>@endif @foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected((int)old('warehouse_id')===(int)$warehouse->id || $warehouses->count()===1)>{{ $warehouse->name }}</option>@endforeach</select></div><div class="ret-field"><label>{{ t('Supplier','সরবরাহকারী') }}</label><select required class="ret-input" name="supplier_id"><option value="">—</option>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div><div class="ret-field"><label>{{ t('Notes','নোট') }}</label><input name="notes" class="ret-input"></div></div>
<hr class="ret-divider">@php $purchaseMode=true; @endphp @include('public.business.admin.retail._cart_editor')<button class="ret-btn alt" name="intent" value="draft">{{ t('Save Draft','ড্রাফট সংরক্ষণ') }}</button> <button class="ret-btn" name="intent" value="submit">{{ t('Submit for Approval','অনুমোদনের জন্য জমা') }}</button></form>
</main></div>
@endsection

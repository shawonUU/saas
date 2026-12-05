@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.shared.list-ui.styles')
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><h1>{{ t('Stock Adjustment','স্টক সমন্বয়') }}</h1><p>{{ t('Business workspace','বিজনেস ওয়ার্কস্পেস') }}</p></div><div class="ret-actions"><a class="ret-btn alt" href="{{ route('business.admin.dashboard') }}">{{ t('Dashboard','ড্যাশবোর্ড') }}</a></div></div>
@if(session('success'))<div class="ret-toast">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ret-error">{{ $errors->first() }}</div>@endif
@if($permissions['create'] ?? false)
<form class="ret-card" method="POST" action="{{ route('business.admin.inventory.movements.stock-adjustment.store') }}">@csrf<input type="hidden" name="branch_context_id" value="{{ request()->attributes->get('current_branch')?->id }}"><input type="hidden" name="request_key" value="{{ old('request_key',(string)\Illuminate\Support\Str::uuid()) }}"><div class="ret-grid"><div class="ret-field"><label>{{ t('Warehouse','গুদাম') }}</label><select class="ret-input" name="warehouse_id" required>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected((int)old('warehouse_id')===(int)$warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select></div><div class="ret-field"><label>{{ t('Variant' ,'ভ্যারিয়েন্ট') }}</label><select class="ret-input" required name="variant_id"><option value="">—</option>@foreach($variants as $variant)<option value="{{ $variant->id }}">{{ $variant->product?->name }} / {{ $variant->sku }} ({{ $variant->stock }})</option>@endforeach</select></div><div class="ret-field"><label>{{ t('Quantity (+ adds / - removes)','পরিমাণ (+ বাড়বে / - কমবে)') }}</label><input required class="ret-input" type="number" name="quantity" step=".001" placeholder="e.g. -2 or 5"></div><div class="ret-field"><label>{{ t('Reason','কারণ') }}</label><input required class="ret-input" name="note" maxlength="255"></div></div><button class="ret-btn" style="margin-top:15px">{{ t('Submit Adjustment','সমন্বয় জমা দিন') }}</button></form>
@endif
@php $columns=['code'=>'Reference','warehouse_id'=>'Warehouse','variant_id'=>'Variant','quantity'=>'Quantity','unit_cost'=>'Cost','note'=>'Reason','approval_status'=>'Approval Status','posting_status'=>'Posting Status','created_at'=>'Created','posted_at'=>'Posted At']; @endphp
@include('public.business.admin.retail._table')
</main></div>
@endsection

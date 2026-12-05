@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><h1>{{ t('Branch Prices & Availability','শাখার মূল্য ও পণ্যের প্রাপ্যতা') }}</h1><p>{{ $branch->name }} · {{ t('Sales Order, Retail POS and Restaurant POS only','শুধু সেলস অর্ডার, রিটেইল পস ও রেস্টুরেন্ট পস') }}</p></div></div>
@if(session('success'))<div class="ret-toast">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ret-error">{{ $errors->first() }}</div>@endif
<p>{{ t('Leave the override price blank to use the business price. Pending changes do not affect sales. Finish affected open or pending orders before changing a variant.','বিজনেসের মূল্য ব্যবহার করতে শাখার মূল্য খালি রাখুন। অপেক্ষমাণ পরিবর্তন বিক্রয়ে কার্যকর হবে না। পরিবর্তনের আগে সংশ্লিষ্ট চলমান বা অপেক্ষমাণ অর্ডার শেষ করুন।') }}</p>
<form method="GET" action="{{ route('business.admin.configurations.products.branch-settings.index') }}" class="ret-toolbar"><input name="search" value="{{ $search }}" placeholder="{{ t('Search product or SKU','পণ্য বা এসকেইউ খুঁজুন') }}"><button class="ret-btn">{{ t('Search','খুঁজুন') }}</button></form>
<div style="overflow:auto"><table class="ret-table" style="width:100%;min-width:780px"><thead><tr><th>{{ t('Product / Variant','পণ্য / ভ্যারিয়েন্ট') }}</th><th>{{ t('Business Price','বিজনেস মূল্য') }}</th><th>{{ t('Current Price','বর্তমান মূল্য') }}</th><th>{{ t('Branch Settings','শাখা সেটিংস') }}</th></tr></thead><tbody>
@forelse($records as $record)
@php $override=$overrides->get($record->id); $waiting=$pending->has($record->id); @endphp
<tr><td>{{ t($record->product->name,$record->product->name_bn) }}<br><small>{{ $record->sku }} · {{ $record->size?->name }} {{ $record->color?->name }}</small></td><td>{{ number_format((float)$record->price,2) }}</td><td>{{ number_format((float)($override?->selling_price??$record->price),2) }}<br><small>{{ $override&&!$override->is_available?t('Not for sale','বিক্রয় বন্ধ'):t('Available','বিক্রয়যোগ্য') }}</small></td><td>
@if($waiting)<strong>{{ t('Pending approval','অনুমোদনের অপেক্ষায়') }}</strong>
@elseif($permissions['update'])
<form method="POST" action="{{ route('business.admin.configurations.products.branch-settings.update',['record'=>$record->id]) }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
@csrf @method('PUT')
<input type="hidden" name="branch_id" value="{{ $branch->id }}"><input type="hidden" name="branch_context_id" value="{{ $branch->id }}"><input type="hidden" name="version" value="{{ $versions[$record->id] }}">
<input aria-label="{{ t('Override price','শাখার মূল্য') }}" name="price" type="number" min="0" max="9999999999.99" step="0.01" style="width:135px" value="{{ $override?->selling_price }}" placeholder="{{ t('Inherit price','ডিফল্ট মূল্য') }}">
<select name="available" aria-label="{{ t('Availability','প্রাপ্যতা') }}"><option value="1" @selected(!$override||$override->is_available)>{{ t('Available','বিক্রয়যোগ্য') }}</option><option value="0" @selected($override&&!$override->is_available)>{{ t('Unavailable','বিক্রয় বন্ধ') }}</option></select>
<button class="ret-btn">{{ t('Save','সংরক্ষণ') }}</button>@if($override)<button class="ret-btn alt" name="reset" value="1">{{ t('Reset','ডিফল্ট') }}</button>@endif
</form>
@else<small>{{ $override?t('Branch override','শাখার নিজস্ব সেটিংস'):t('Business default','বিজনেস ডিফল্ট') }}</small>@endif
</td></tr>
@empty<tr><td colspan="4">{{ t('No active saleable variants found.','বিক্রয়যোগ্য ভ্যারিয়েন্ট পাওয়া যায়নি।') }}</td></tr>@endforelse
</tbody></table></div>
{{ $records->links() }}
</main></div>
@endsection

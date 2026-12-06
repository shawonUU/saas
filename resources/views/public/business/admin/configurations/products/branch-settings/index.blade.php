@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.shared.list-ui.styles')
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><h1>{{ t('Branch Prices & Availability','শাখার মূল্য ও পণ্যের প্রাপ্যতা') }}</h1><p>{{ $branch->name }} · {{ t('Sales Order, Retail POS and Restaurant POS only','শুধু সেলস অর্ডার, রিটেইল পস ও রেস্টুরেন্ট পস') }}</p></div></div>
@if(session('success'))<div class="ret-toast">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ret-error">{{ $errors->first() }}</div>@endif
<p>{{ t('Leave the override price blank to use the business price. Pending changes do not affect sales. Finish affected open or pending orders before changing a variant.','বিজনেসের মূল্য ব্যবহার করতে শাখার মূল্য খালি রাখুন। অপেক্ষমাণ পরিবর্তন বিক্রয়ে কার্যকর হবে না। পরিবর্তনের আগে সংশ্লিষ্ট চলমান বা অপেক্ষমাণ অর্ডার শেষ করুন।') }}</p>
<section class="cfg-panel ui-record-panel"><form method="GET" action="{{ route('business.admin.configurations.products.branch-settings.index') }}" class="ui-basic-toolbar"><input class="cfg-input" name="search" value="{{ $search }}" placeholder="{{ t('Search product or SKU','পণ্য বা এসকেইউ খুঁজুন') }}" aria-label="{{ t('Search product or SKU','পণ্য বা এসকেইউ খুঁজুন') }}"><select class="cfg-input cfg-small" name="per_page" aria-label="{{ t('Rows per page','প্রতি পৃষ্ঠায় সারি') }}" onchange="this.form.requestSubmit()">@foreach([10,15,25,50,100] as $size)<option value="{{ $size }}" @selected($records->perPage()===$size)>{{ $size }} {{ t('per page','প্রতি পৃষ্ঠায়') }}</option>@endforeach</select><button class="cfg-btn cfg-primary">{{ t('Search','খুঁজুন') }}</button><a class="cfg-btn" href="{{ url()->current() }}">{{ t('Reset','রিসেট') }}</a></form><div class="cfg-table-scroll"><table class="cfg-table ret-table"><thead><tr><th>{{ t('Product / Variant','পণ্য / ভ্যারিয়েন্ট') }}</th><th>{{ t('Business Price','বিজনেস মূল্য') }}</th><th>{{ t('Current Price','বর্তমান মূল্য') }}</th><th scope="col">{{ t('Approval Status','অনুমোদনের অবস্থা') }}</th><th data-admin-actions>{{ t('Branch Settings','শাখা সেটিংস') }}</th></tr></thead><tbody>
@forelse($records as $record)
@php $override=$overrides->get($record->id); $waiting=$pending->has($record->id); @endphp
<tr><td>{{ t($record->product->name,$record->product->name_bn) }}<br><small>{{ $record->sku }} · {{ $record->size?->name }} {{ $record->color?->name }}</small></td><td>{{ number_format((float)$record->price,2) }}</td><td>{{ number_format((float)($override?->selling_price??$record->price),2) }}<br><small>{{ $override&&!$override->is_available?t('Not for sale','বিক্রয় বন্ধ'):t('Available','বিক্রয়যোগ্য') }}</small></td><td>@include('portals.partials.approval-status',['approvalValue'=>($waiting ? 'Pending' : $approvalStatuses->get($record->id))])</td><td>
@if($waiting)<strong>{{ t('Pending approval','অনুমোদনের অপেক্ষায়') }}</strong>
@elseif($permissions['update'])
<div class="ui-row-actions"><button type="button" class="ret-btn alt" data-listui-open="branch-price-{{ $record->id }}">{{ t('Edit Branch Settings','শাখা সেটিংস সম্পাদনা') }}</button></div><div class="cfg-modal listui-overlay" id="branch-price-{{ $record->id }}" data-listui-modal hidden><div class="cfg-dialog listui-dialog" role="dialog" aria-modal="true" aria-labelledby="branch-price-{{ $record->id }}-title" tabindex="-1"><div class="cfg-dialog-header listui-dialog-head"><h2 id="branch-price-{{ $record->id }}-title">{{ t('Edit Branch Settings','শাখা সেটিংস সম্পাদনা') }}</h2><button type="button" class="cfg-dialog-close listui-dialog-close" data-listui-close aria-label="{{ t('Close','বন্ধ') }}">×</button></div><div class="listui-dialog-body"><form method="POST" action="{{ route('business.admin.configurations.products.branch-settings.update',['record'=>$record->id]) }}" class="ui-branch-price-form">
@csrf @method('PUT')
<input type="hidden" name="branch_id" value="{{ $branch->id }}"><input type="hidden" name="branch_context_id" value="{{ $branch->id }}"><input type="hidden" name="version" value="{{ $versions[$record->id] }}">
<input aria-label="{{ t('Override price','শাখার মূল্য') }}" name="price" type="number" min="0" max="9999999999.99" step="0.01" class="ret-input" value="{{ $override?->selling_price }}" placeholder="{{ t('Inherit price','ডিফল্ট মূল্য') }}">
<select class="ret-input" name="available" aria-label="{{ t('Availability','প্রাপ্যতা') }}"><option value="1" @selected(!$override||$override->is_available)>{{ t('Available','বিক্রয়যোগ্য') }}</option><option value="0" @selected($override&&!$override->is_available)>{{ t('Unavailable','বিক্রয় বন্ধ') }}</option></select>
<button class="ret-btn">{{ t('Save','সংরক্ষণ') }}</button>@if($override)<button class="ret-btn alt" name="reset" value="1">{{ t('Reset','ডিফল্ট') }}</button>@endif
</form></div></div></div>
@else<small>{{ $override?t('Branch override','শাখার নিজস্ব সেটিংস'):t('Business default','বিজনেস ডিফল্ট') }}</small>@endif
</td></tr>
@empty<tr><td colspan="5">{{ t('No active saleable variants found.','বিক্রয়যোগ্য ভ্যারিয়েন্ট পাওয়া যায়নি।') }}</td></tr>@endforelse
</tbody></table></div>
@include('public.business.admin.shared.list-ui.pagination',['paginator'=>$records])</section>
</main></div>
@include('public.business.admin.shared.list-ui.scripts')
@endsection

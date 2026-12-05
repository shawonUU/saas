@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">@include('public.business.admin.retail._styles')
@include('public.business.admin.sidebar')<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow">{{ t('Sales','বিক্রয়') }} / {{ t('Reports','রিপোর্ট') }}</div><h1>{{ t('Cash & Bank Movements','নগদ ও ব্যাংক লেনদেন') }}</h1></div></div>
@include('public.business.admin.retail.reports._finance_scope',['financeDates'=>true])
<p class="ret-help">{{ t('Posted cash and bank movements, including internal transfers; not a cash-flow statement or branch bank balance.','অভ্যন্তরীণ স্থানান্তরসহ পোস্ট করা নগদ ও ব্যাংক লেনদেন; এটি পূর্ণ নগদ প্রবাহ বিবরণী বা শাখার ব্যাংক ব্যালেন্স নয়।') }}</p>@php $columns=['journal_id'=>'Journal','account_id'=>'Account ID','debit'=>'Cash In','credit'=>'Cash Out','created_at'=>'Date']; @endphp @include('public.business.admin.retail._table')
</main></div>@endsection
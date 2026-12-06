@extends('public.business.admin.layout')
@push('styles')
@include('public.business.admin.configurations._workspace_styles')
@endpush
@section('content')
<div class="workspace-layout">
    @include('public.business.admin.sidebar')
    <div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
    <main class="workspace-content" style="padding:24px">
        <div class="ws-toolbar"><div><small>{{ navName($module) }} / {{ navName($menu) }}</small><h1>{{ navName($child ?? $menu) }}</h1></div></div>
        <section class="ws-panel"><h2>{{ navName($child ?? $menu) }}</h2><p>{{ t('This menu is assigned and access-checked. Its business functionality has not been built in this project yet.','এই মেনুর অ্যাক্সেস যাচাই করা হয়েছে। এই প্রজেক্টে পেজটির ব্যবসায়িক ফাংশন এখনো তৈরি হয়নি।') }}</p><a class="ws-button" href="{{ route('business.admin.dashboard',['business'=>$business->domain]) }}">{{ t('Back to dashboard','ড্যাশবোর্ডে ফিরুন') }}</a></section>
    </main>
</div>
@endsection

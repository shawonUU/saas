@extends('public.business.public.ecommerce.account.shell')
@section('title',t('Notifications','নোটিফিকেশন'))
@section('account_heading',t('Notifications','নোটিফিকেশন'))
@section('account_content')
<div class="ec-card"><div class="ec-row"><h2>{{ t('Order updates','অর্ডার আপডেট') }} <span class="ec-tag">{{ $unread }} {{ t('Unread','অপঠিত') }}</span></h2><form method="POST" action="{{ route('business.customer.notifications.read-all') }}">@csrf<button class="ec-btn" @disabled(!$unread)>{{ t('Mark all read','সব পঠিত করুন') }}</button></form></div>
<div class="ec-row"><a href="{{ route('business.customer.notifications') }}">{{ t('All','সব') }}</a><a href="{{ route('business.customer.notifications',['status'=>'unread']) }}">{{ t('Unread only','শুধু অপঠিত') }}</a></div>
@forelse($notices as $notice)
@php($labels=\App\Services\Public\Business\Public\Ecommerce\Account\Notifications\CustomerOrderNotifications::LABELS[$notice->event_type]??['Order update','অর্ডার আপডেট'])
<div class="ec-row"><div><strong>{{ t(...$labels) }}</strong> @if(!$notice->read_at)<span class="ec-tag">{{ t('New','নতুন') }}</span>@endif<p class="ec-muted">{{ \Illuminate\Support\Carbon::parse($notice->created_at)->format('d M Y, H:i') }}</p><a href="{{ route('business.customer.orders.show',['order'=>$notice->order_id]) }}">{{ t('View order','অর্ডার দেখুন') }}</a></div>@if(!$notice->read_at)<form method="POST" action="{{ route('business.customer.notifications.read',['notice'=>$notice->id]) }}">@csrf<button class="ec-btn">{{ t('Mark read','পঠিত করুন') }}</button></form>@endif</div>
@empty<p>{{ t('No notifications yet.','এখনো কোনো নোটিফিকেশন নেই।') }}</p>@endforelse
@include('public.business.public.ecommerce.account.pagination',['page'=>$notices])
<p class="ec-muted">{{ t('Updates are a history of observed milestones. Open the order for its current status.','আপডেটগুলো পূর্বের পর্যবেক্ষিত অবস্থার ইতিহাস। বর্তমান অবস্থা জানতে অর্ডার দেখুন।') }}</p></div>
@endsection

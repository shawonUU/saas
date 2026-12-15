@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.shared.list-ui.styles')
@include('public.business.admin.sidebar')<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
 <div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow">{{ t('Delivery & Logistics','ডেলিভারি ও লজিস্টিকস') }} / {{ t('Courier','কুরিয়ার') }}</div><h1>{{ t('Courier Bookings','কুরিয়ার বুকিং') }}</h1><p>{{ t('Book only approved online orders. Check the merchant panel before retrying an unknown booking.','শুধু অনুমোদিত অনলাইন অর্ডার বুক করুন; অজানা ফলাফল হলে merchant panel যাচাই করুন।') }}</p></div></div>
 @if(session('success'))<div class="ret-toast">{{ session('success') }}</div>@endif
 @if($errors->any())<div class="ret-error" role="alert">{{ $errors->first() }}</div>@endif
 @php $courierSubmittingText=t('Submitting… Check provider if uncertain.','পাঠানো হচ্ছে… ফল অনিশ্চিত হলে যাচাই করুন।'); @endphp
 <div class="listui-add"><button type="button" class="ret-btn" data-listui-open="listui-create" @disabled(!$integrations||$orders->isEmpty())>+ {{ t('Book courier','কুরিয়ার বুকিং') }}</button></div>
 <div class="cfg-modal listui-overlay" id="listui-create" data-listui-modal @if($errors->any()) data-listui-reopen="1" @endif hidden>
 <div class="cfg-dialog listui-dialog" role="dialog" aria-modal="true" aria-labelledby="courier-create-title" tabindex="-1"><div class="cfg-dialog-header listui-dialog-head"><h2 id="courier-create-title">{{ t('Book a courier pickup','কুরিয়ার পিকআপ বুক করুন') }}</h2><button type="button" class="cfg-dialog-close" data-listui-close aria-label="{{ t('Close','বন্ধ') }}">×</button></div>
 <div class="listui-dialog-body">
  <form method="POST" action="{{ route(request()->routeIs('business.admin.logistics.*')?'business.admin.logistics.courier.courier-booking.book':'business.admin.ecommerce.online-orders.fulfillment.courier.book') }}" id="courier-book-form">@csrf
   <div class="ret-grid">
    <div class="ret-field"><label>{{ t('Approved online order','অনুমোদিত অনলাইন অর্ডার') }}</label><select class="ret-input" name="order_id" required>@foreach($orders as $order)<option value="{{ $order->id }}" @selected(request('order_id')==$order->id)>{{ $order->order_no }} · {{ $order->customer_name }}</option>@endforeach</select></div>
    <div class="ret-field"><label>{{ t('Courier provider','কুরিয়ার প্রোভাইডার') }}</label><select class="ret-input" name="provider" id="courier-provider" required>@foreach($integrations as $provider)<option value="{{ $provider }}">{{ strtoupper($provider) }}</option>@endforeach</select></div>
    <div class="ret-field" data-provider-pathao><label>{{ t('Pathao City ID','পাঠাও শহর আইডি') }}</label><input class="ret-input" name="recipient_city" type="number" min="1"></div>
    <div class="ret-field" data-provider-pathao><label>{{ t('Pathao Zone ID','পাঠাও জোন আইডি') }}</label><input class="ret-input" name="recipient_zone" type="number" min="1"></div>
    <div class="ret-field" data-provider-pathao><label>{{ t('Pathao Area ID (optional)','পাঠাও এরিয়া আইডি (ঐচ্ছিক)') }}</label><input class="ret-input" name="recipient_area" type="number" min="1"></div>
    <div class="ret-field" data-provider-redx><label>{{ t('REDX Delivery Area ID','রেডএক্স ডেলিভারি এরিয়া আইডি') }}</label><input class="ret-input" name="delivery_area_id" type="number" min="1"></div>
    <div class="ret-field" data-provider-redx><label>{{ t('REDX Delivery Area Name','রেডএক্স এরিয়ার নাম') }}</label><input class="ret-input" name="delivery_area" maxlength="180"></div>
    <div class="ret-field"><label>{{ t('Weight (kg)','ওজন (কেজি)') }}</label><input class="ret-input" type="number" name="item_weight" min="0.1" max="50" step="0.1" value="0.5" required></div>
    <div class="ret-field"><label>{{ t('Instructions','নির্দেশনা') }}</label><input class="ret-input" name="instruction" maxlength="255"></div>
   </div>
   <p class="ret-help">{{ t('Parcel creation is an external action. Never retry an unknown result before checking your courier dashboard.','পার্সেল বুকিং বাহ্যিক কাজ; Unknown হলে merchant panel যাচাই ছাড়া আবার পাঠাবেন না।') }}</p>
   <button type="submit" class="ret-btn" style="margin-top:12px">{{ t('Confirm courier booking','কুরিয়ার বুকিং নিশ্চিত করুন') }}</button>
  </form>
 </div></div></div>
 @php $columns=['order_id'=>'Order','provider'=>'Courier','consignment_id'=>'Tracking','status'=>'Status','created_at'=>'Created'];$rowActions='public.business.admin.retail._rows.courier'; @endphp
 @include('public.business.admin.retail._table')
</main></div>
@include('public.business.admin.shared.list-ui.scripts')
<script>
(function(){
const form=document.getElementById('courier-book-form');if(!form)return;
const provider=form.querySelector('#courier-provider');
function update(){const selected=provider.value;['pathao','redx'].forEach(type=>{form.querySelectorAll('[data-provider-'+type+']').forEach(row=>{const show=type===selected;row.hidden=!show;row.querySelectorAll('input').forEach(input=>{input.required=show&&!(input.name==='recipient_area');input.disabled=!show;});});});}
provider.addEventListener('change',update);update();
form.addEventListener('submit',()=>{const button=form.querySelector('button[type=submit]');button.disabled=true;button.textContent=@js($courierSubmittingText);});
})();
</script>
@endsection

<nav class="order-nav" aria-label="{{ t('Sales orders','বিক্রয় অর্ডার') }}">
 @if(($canCreateMenu ?? false) && ($createPermissions['create'] ?? false) && ($salesPermissions['create'] ?? false))
  <a class="ret-btn {{ request()->routeIs('business.admin.sales.create-order.*','business.admin.sales.orders.create') ? '' : 'alt' }}" href="{{ route('business.admin.sales.create-order.index') }}">+ {{ t('Create Order','অর্ডার তৈরি') }}</a>
 @endif
 @if($canOrders ?? false)<a class="ret-btn {{ request()->routeIs('business.admin.sales.orders.index') ? '' : 'alt' }}" href="{{ route('business.admin.sales.orders.index') }}">{{ t('All Orders','সকল অর্ডার') }}</a>@endif
 @if($canOnlineList ?? false)<a class="ret-btn {{ request()->routeIs('business.admin.sales.online-orders.*') ? '' : 'alt' }}" href="{{ route('business.admin.sales.online-orders.index') }}">{{ t('Online Orders','অনলাইন অর্ডার') }}</a>@endif
</nav>
